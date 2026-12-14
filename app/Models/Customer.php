<?php

namespace App\Models;

use App\Enums\Gender;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Enums\WorkflowTransition;
use App\Models\Concerns\RecordsAuditLogs;
use App\Services\CustomerValidationService;
use App\Traits\HasPopScope;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use NotificationChannels\WebPush\HasPushSubscriptions;

#[Fillable([
    'person_id',
    'customer_code',
    'old_customer_id',
    'old_request_id',
    'cid',
    'full_name',
    'identity_number',
    'gender',
    'customer_type',
    'company_name',
    'npwp',
    'email',
    'primary_phone',
    'alternative_phone',
    'registration_date',
    'registered_by_name',
    'data_completeness_status',
    'pop_id',
    'distribution_id',
    'mini_pop_id',
    'collector_id',
    'collecting_agent_id',
    'status',
    'rejected_at',
    'cancel_category_id',
    'terminated_at',
    'termination_reason_id',
    'termination_note',
    'address',
    'latitude',
    'longitude',
    'city_id',
    'district_id',
    'village_id',
    'internet_package_id',
    'contract_period_months',
    'discount_amount',
    'tax_percent',
    'sales_code',
    'agent_code',
    'referral_customer_code',
    'sales_user_id',
    'agent_id',
    'referral_agent_user_id',
    'referral_customer_id',
    'ont_sn',
    'odp_code',
    'olt_code',
    'vlan_id',
    'foto_rumah',
    'foto_kontrak',
    'created_by',
    'updated_by',
    'pending_initial_invoice',
])]
class Customer extends Model
{
    use HasFactory, HasPopScope, HasPushSubscriptions, Notifiable, RecordsAuditLogs;

    protected string $auditModule = 'Data Pelanggan';

    /**
     * Jumlah antrean Verifikasi Registrasi yang kelihatan user — satu sumber
     * untuk badge sidebar (render awal di View Composer) dan refresh realtime
     * (CustomerRegistrationVerificationController::badgeCount).
     */
    public static function awaitingRegistrationVerificationCount(User $user): int
    {
        return static::applyUserScope($user)
            ->where('status', WorkflowTransition::REGISTERED->value)
            ->count();
    }

    protected array $auditHidden = [
        'foto_rumah',
        'foto_kontrak',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'registration_date' => 'datetime',
            'rejected_at' => 'datetime',
            // Kategori Cancel registrasi — diisi CS dari Laporan CS (lihat enum).
            'terminated_at' => 'datetime',
            'gender' => Gender::class,
            // Snapshot Invoice AWAL yang belum terbit (kategori Bisnis,
            // nunggu BD) — lihat migration
            // add_pending_initial_invoice_to_customers_table.
            'pending_initial_invoice' => 'array',
        ];
    }

    /**
     * @return BelongsTo<City, $this>
     */
    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    /**
     * @return BelongsTo<District, $this>
     */
    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    /**
     * @return BelongsTo<Village, $this>
     */
    public function village(): BelongsTo
    {
        return $this->belongsTo(Village::class);
    }

    /**
     * @return BelongsTo<InternetPackage, $this>
     */
    public function internetPackage(): BelongsTo
    {
        return $this->belongsTo(InternetPackage::class, 'internet_package_id');
    }

    /**
     * Sales (User berrole sales) yang mendaftarkan pelanggan ini — FK asli
     * sejak Skema 3 (2026-09-12), dipakai untuk agregasi omset Busdev.
     * `sales_code` (varchar) tetap ada sebagai fallback tampilan data lama.
     *
     * @return BelongsTo<User, $this>
     */
    public function salesUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sales_user_id');
    }

    /**
     * Alasan Putus Langganan (ADHOC-69) — klasifikasi master, sumber utama
     * kolom Alasan di List Putus (menggantikan baca AuditLog.new_values).
     *
     * @return BelongsTo<CustomerTerminationReason, $this>
     */
    public function terminationReason(): BelongsTo
    {
        return $this->belongsTo(CustomerTerminationReason::class, 'termination_reason_id');
    }

    /** Kategori Cancel registrasi (Laporan CS) — diisi CS untuk pelanggan `rejected`. */
    public function cancelCategory(): BelongsTo
    {
        return $this->belongsTo(RegistrationCancelCategory::class, 'cancel_category_id');
    }

    /**
     * Riwayat pembebasan tagihan periode (ADHOC-87) — Request Putus
     * Langganan / Cuti Berlangganan.
     *
     * @return HasMany<CustomerBillingWaiver, $this>
     */
    public function billingWaivers(): HasMany
    {
        return $this->hasMany(CustomerBillingWaiver::class);
    }

    /**
     * Pelanggan existing sumber referral — self-referential.
     *
     * @return BelongsTo<Customer, $this>
     */
    public function referralCustomer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'referral_customer_id');
    }

    /**
     * @return BelongsTo<SubscriptionStatus, $this>
     */
    public function subscriptionStatus(): BelongsTo
    {
        return $this->belongsTo(SubscriptionStatus::class, 'status', 'code');
    }

    /**
     * @return BelongsTo<Pop, $this>
     */
    public function pop(): BelongsTo
    {
        return $this->belongsTo(Pop::class);
    }

    /**
     * Identitas orang di balik baris pelanggan ini. Satu person bisa punya
     * banyak customer (daftar ulang, pindah kontrak) — lihat rancangan
     * persons. Nullable selama backfill belum jalan.
     *
     * @return BelongsTo<Person, $this>
     */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /**
     * The distribution area this customer belongs to.
     * Used as part of CID generation: {pop.cid_prefix}{olt_number}{distribution.code}...
     *
     * @return BelongsTo<Distribution, $this>
     */
    public function distribution(): BelongsTo
    {
        return $this->belongsTo(Distribution::class);
    }

    /**
     * POP (OLT) spesifik customer ini — di-assign pasca pemasangan/aktivasi,
     * gak diisi saat registrasi (registrasi cuma pilih Region via pop_id).
     * Dipakai buat resolve segmen POP di CID (lihat Pop::resolveMiniPopSegment()).
     *
     * @return BelongsTo<Pop, $this>
     */
    public function miniPop(): BelongsTo
    {
        return $this->belongsTo(Pop::class, 'mini_pop_id');
    }

    /**
     * Kolektor yang rutin menagih pelanggan ini — rute permanen, nullable &
     * reassignable (docs/plan/analisa-billing-tagihan-pembayaran-kolektor.md
     * §B-3). Beda dari `payments.collected_by` (snapshot per transaksi).
     *
     * @return BelongsTo<User, $this>
     */
    public function collector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'collector_id');
    }

    /**
     * Agent yang mereferensikan pelanggan ini — akun agent penagih (user role
     * `agent`), satu-satunya identitas agent sejak 2026-12-12
     * (rancangan-satu-master-agent.md). Bisa beda orang dengan
     * `collectingAgent()`: yang membawa pelanggan belum tentu yang menagih.
     *
     * @return BelongsTo<User, $this>
     */
    public function referralAgent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referral_agent_user_id');
    }

    /**
     * Agent penagih pelanggan ini — anak kolektor `collector_id`. BUKAN
     * `referralAgent()` (kolom `referral_agent_user_id`): yang mereferensikan dan yang
     * menagih adalah dua fakta berbeda (rancangan-agent-penagih.md §5.2).
     *
     * @return BelongsTo<User, $this>
     */
    public function collectingAgent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'collecting_agent_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * @return HasOne<CustomerAddress, $this>
     */
    public function customerAddress(): HasOne
    {
        return $this->hasOne(CustomerAddress::class);
    }

    /**
     * @return HasOne<CustomerService, $this>
     */
    public function customerService(): HasOne
    {
        return $this->hasOne(CustomerService::class);
    }

    /**
     * Baris modul Customer Acquisition (dipakai tim Busdev) — cuma ada
     * kalau pelanggan ini pernah diverifikasi admin (WorkflowTransition
     * ACTIVE). Dibuat sekali oleh CustomerObserver.
     */
    public function customerAcquisition(): HasOne
    {
        return $this->hasOne(CustomerAcquisition::class);
    }

    /**
     * Kategori paket pelanggan ini — dipakai di dua tempat yang perlu tau
     * "kategori paket ini butuh validasi Business Development (BD) atau
     * tidak" SEBELUM baris `CustomerAcquisition` sempat ada:
     * `CustomerVerificationController::finalVerify()` (nentuin ACTIVE
     * langsung atau nyangkut di WAITING_BUSINESS_DEVELOPMENT_VERIFICATION
     * dulu) dan `BusinessDevelopmentVerificationController` (antrean BD).
     * Butuh `customerService.internetPackage` sudah di-eager-load — pola
     * sama `CustomerAcquisition::packageCategory()`.
     */
    public function packageCategory(): ?PackageCategory
    {
        $categoryName = $this->customerService?->internetPackage?->category;

        if (! $categoryName) {
            return null;
        }

        static $cache = [];

        return $cache[$categoryName] ??= PackageCategory::with('installationFeeApprovalRole')->where('name', $categoryName)->first();
    }

    public function needsBusdevInstallationFeeVerification(): bool
    {
        return (bool) $this->packageCategory()?->needsInstallationFeeValidation();
    }

    /**
     * Gerbang aksi "Verifikasi & Aktifkan" di
     * `/business-development-verifications` — pola identik
     * `CustomerAcquisition::canBeValidatedBy()` (dua jalur: override
     * permission via Role Matrix, atau role user cocok dengan yang dipilih
     * admin di Master Kategori Paket). Duplikasi kecil disengaja: dua model
     * beda siklus hidup (sebelum vs sesudah baris CustomerAcquisition ada),
     * memaksakan satu sumber lewat relasi/trait di titik ini menambah
     * coupling yang tidak sepadan buat ~10 baris logic.
     */
    public function canInstallationFeeBeValidatedBy(User $user): bool
    {
        if ($user->hasPermission('customer_acquisitions.installation_fee.update')) {
            return true;
        }

        $requiredRole = $this->packageCategory()?->installationFeeApprovalRole;

        return $requiredRole !== null && $user->role_id === $requiredRole->id;
    }

    /**
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /**
     * SELURUH kasus isolir pelanggan ini, lintas layanan
     * (docs/plan/Rancangan_Monitoring_Isolir_Pelanggan.md §21) — menggantikan
     * `isolirQueueEntries`/`activeIsolirQueueEntry` (ADHOC-306, belum pernah
     * commit). Lihat `CustomerService::isolationCases()` untuk per-layanan.
     *
     * @return HasMany<IsolationCase, $this>
     */
    public function isolationCases(): HasMany
    {
        return $this->hasMany(IsolationCase::class);
    }

    /**
     * Riwayat kunjungan kolektor — termasuk kunjungan yang tidak menghasilkan
     * uang. Dipakai laporan aging untuk memunculkan pola "berulang tidak ada
     * orang tapi tunggakannya menua"
     * (docs/plan/kolektor/analisa-alur-kolektor-2.0.md §12).
     *
     * @return HasMany<CollectorVisit, $this>
     */
    public function collectorVisits(): HasMany
    {
        return $this->hasMany(CollectorVisit::class);
    }

    /**
     * @return HasOne<Invoice, $this>
     */
    public function latestInvoice(): HasOne
    {
        return $this->hasOne(Invoice::class)->latestOfMany();
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Ledger Saldo Pelanggan (ADHOC-92) — dipakai `billing:apply-balance`
     * buat menyaring pelanggan yang PERNAH punya mutasi, sebelum menghitung
     * saldo berjalannya lewat CustomerBalanceService::balance().
     *
     * @return HasMany<CustomerBalanceMutation, $this>
     */
    public function customerBalanceMutations(): HasMany
    {
        return $this->hasMany(CustomerBalanceMutation::class);
    }

    /**
     * Ledger saldo pelanggan (kredit lebih bayar, debit pemakaian). Jumlah
     * saldo berjalan TIDAK disimpan di kolom Customer — selalu dihitung
     * [[CustomerBalanceService::balance()]] dari baris-baris ini.
     *
     * @return HasMany<CustomerBalanceMutation, $this>
     */
    public function balanceMutations(): HasMany
    {
        return $this->hasMany(CustomerBalanceMutation::class);
    }

    /**
     * @return HasOne<Payment, $this>
     */
    public function latestPayment(): HasOne
    {
        return $this->hasOne(Payment::class)->latestOfMany('payment_date');
    }

    /**
     * Kredensial login portal pelanggan (docs/api/api-portal-pelanggan/,
     * Fase 2). Password TIDAK menempel di sini — lihat docblock
     * CustomerPortalAccount kenapa tabel terpisah.
     *
     * @return HasOne<CustomerPortalAccount, $this>
     */
    public function portalAccount(): HasOne
    {
        return $this->hasOne(CustomerPortalAccount::class);
    }

    /**
     * Riwayat ticketing pelanggan ini (docs/api/api-portal-pelanggan/ Fase 4
     * & Fase 2 prasyarat). Kolom `tickets.customer_id` sudah ada sejak lama
     * (2026_07_23_000001_create_tickets_table.php) dengan restrictOnDelete
     * — relasinya saja yang belum pernah ditulis sampai sekarang.
     *
     * @return HasMany<Ticket, $this>
     */
    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    /**
     * SEMUA token QR pelanggan ini seumur hidup, termasuk yang sudah dicabut
     * (docs/plan/qr-code/rancangan-qr-pelanggan-final.md §4.1) — jangan
     * dipakai buat cek "punya QR aktif?", pakai activeQrToken().
     *
     * @return HasMany<CustomerQrToken, $this>
     */
    public function qrTokens(): HasMany
    {
        return $this->hasMany(CustomerQrToken::class);
    }

    /**
     * Unit SERIALIZED yang terpasang di pelanggan ini (ADHOC-54) — cuma
     * traceability, BUKAN sumber kebenaran device terpasang. Sumber kebenaran
     * tetap `customerTechnicalDetail` (SN modem, ODP, dst) — lihat §29.3
     * warehouse_inventory_asset_traceability_analysis.md.
     */
    public function inventorySerials(): HasMany
    {
        return $this->hasMany(InventorySerial::class);
    }

    /**
     * Penempatan port jaringan (ODP) pelanggan ini.
     *
     * @return HasMany<NetworkPortAssignment, $this>
     */
    public function portAssignments(): HasMany
    {
        return $this->hasMany(NetworkPortAssignment::class);
    }

    /**
     * @return list<array{name:string,serial_number:string,source:string}>
     */
    public function networkPortModems(): array
    {
        $modems = [];

        $add = function (?string $serialNumber, string $name, string $source) use (&$modems): void {
            $serialNumber = trim((string) $serialNumber);
            if ($serialNumber === '') {
                return;
            }

            foreach ($modems as $index => $modem) {
                if (strcasecmp($modem['serial_number'], $serialNumber) === 0) {
                    $modems[$index]['source'] .= ' + '.$source;

                    return;
                }
            }

            $modems[] = [
                'name' => $name,
                'serial_number' => $serialNumber,
                'source' => $source,
            ];
        };

        $device = $this->customerDevice;
        $knownSerials = array_filter([
            $device?->serial_number,
            $this->customerTechnicalDetail?->router_or_ont_serial,
            $this->ont_sn,
        ]);

        foreach ($this->inventorySerials as $serial) {
            $isModemCategory = $serial->item?->category?->code === 'modem_ont';
            $matchesCustomerRecord = collect($knownSerials)->contains(
                fn ($knownSerial): bool => strcasecmp(trim((string) $knownSerial), trim($serial->serial_number)) === 0
            );
            if ($isModemCategory || $matchesCustomerRecord) {
                $add($serial->serial_number, $serial->item?->name ?? 'Modem/ONT', 'Gudang');
            }
        }

        if ($device && in_array(strtolower((string) $device->device_type), ['ont', 'onu', 'modem'], true)) {
            $deviceName = trim(($device->brand ?? '').' '.($device->model ?? ''));
            $add($device->serial_number, $deviceName ?: 'Modem/ONT', 'Perangkat pelanggan');
        }

        $add($this->customerTechnicalDetail?->router_or_ont_serial, 'Modem/ONT', 'Data teknis');
        $add($this->ont_sn, 'Modem/ONT', 'Data pelanggan lama');

        return $modems;
    }

    /**
     * Invariant: maksimal satu baris `revoked_at IS NULL` per pelanggan,
     * ditegakkan CustomerQrTokenObserver::creating() — relasi ini aman
     * dipakai sebagai "token QR yang lagi berlaku".
     *
     * @return HasOne<CustomerQrToken, $this>
     */
    public function activeQrToken(): HasOne
    {
        return $this->hasOne(CustomerQrToken::class)->whereNull('revoked_at');
    }

    /**
     * @return HasMany<CustomerSurvey, $this>
     */
    public function surveys(): HasMany
    {
        return $this->hasMany(CustomerSurvey::class);
    }

    /**
     * @return HasMany<CustomerInstallation, $this>
     */
    public function installations(): HasMany
    {
        return $this->hasMany(CustomerInstallation::class);
    }

    /**
     * @return HasMany<CustomerCableCrossing, $this>
     */
    public function cableCrossings(): HasMany
    {
        return $this->hasMany(CustomerCableCrossing::class);
    }

    /**
     * @return HasMany<Task, $this>
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function fopTasks(): HasMany
    {
        return $this->hasMany(FopTask::class);
    }

    /**
     * Semua laporan task Ambil Modem (DEAC) pelanggan ini, lintas task.
     * Batas "kasus penarikan" (sejak putus langganan terakhir) TIDAK
     * dipasang di sini — lihat DeviceRetrievalReviewService::constrainToCase().
     *
     * @return HasManyThrough<TaskDeviceRetrieval, Task, $this>
     */
    public function deviceRetrievals(): HasManyThrough
    {
        return $this->hasManyThrough(TaskDeviceRetrieval::class, Task::class);
    }

    /**
     * Get the latest survey.
     *
     * @return HasOne<CustomerSurvey, $this>
     */
    public function latestSurvey(): HasOne
    {
        return $this->hasOne(CustomerSurvey::class)->latestOfMany();
    }

    /**
     * Kapan survey pelanggan selesai — titik mulai SLA pemasangan. Task survey
     * `selesai` didahulukan; survey yang dilaporkan tanpa dijadwalkan FOP
     * Task-nya DIBATALKAN, jadi waktunya cuma ada di data survey. Jangan baca
     * `tasks` saja: countdown berhenti di "Belum Mulai".
     */
    public function surveyCompletedAt(): ?Carbon
    {
        $this->loadMissing('tasks');

        $surveyTask = $this->tasks
            ->where('task_type', TaskType::SURVEY)
            ->where('status', TaskStatus::SELESAI)
            ->sortByDesc('completed_at')
            ->first();

        return $surveyTask?->completed_at ?? $this->loadMissing('latestSurvey')->latestSurvey?->completed_at;
    }

    /**
     * @return HasOne<CustomerInstallation, $this>
     */
    public function latestInstallation(): HasOne
    {
        return $this->hasOne(CustomerInstallation::class)->latestOfMany();
    }

    /**
     * @return HasOne<CustomerDevice, $this>
     */
    public function customerDevice(): HasOne
    {
        return $this->hasOne(CustomerDevice::class);
    }

    /**
     * @return HasMany<CustomerAdditionalDevice, $this>
     */
    public function additionalDevices(): HasMany
    {
        return $this->hasMany(CustomerAdditionalDevice::class);
    }

    /**
     * Riwayat pengambilan modem dari pelanggan ini (ADHOC-88). Tetap utuh
     * walau `customer_devices.device_retrieved_at` direset saat Langganan Lagi.
     *
     * @return HasMany<DeviceRetrievalLog, $this>
     */
    public function deviceRetrievalLogs(): HasMany
    {
        return $this->hasMany(DeviceRetrievalLog::class)->orderByDesc('retrieved_at');
    }

    /**
     * @return HasOne<CustomerTechnicalDetail, $this>
     */
    public function customerTechnicalDetail(): HasOne
    {
        return $this->hasOne(CustomerTechnicalDetail::class);
    }

    /**
     * @return HasMany<CustomerDocument, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(CustomerDocument::class);
    }

    /**
     * Auto-update data_completeness_status whenever the model is saved.
     * Uses CustomerValidationService to derive the correct status.
     */
    protected static function boot(): void
    {
        parent::boot();

        static::saved(function (Customer $customer) {
            $customer->recalculateCompleteness();
        });
    }

    /**
     * Recalculate completeness and update the database column quietly.
     */
    public function recalculateCompleteness(): void
    {
        $this->unsetRelation('customerService');
        $this->unsetRelation('customerAddress');

        // validate() me-loadMissing relasi (customerDevice, detail teknis, ...)
        // ke instance INI. Kalau dibiarkan, relasi yang saat itu belum ada
        // tercache `null` — kode yang membuat device sesudah save lalu membaca
        // $customer->customerDevice dapat null basi (ketahuan 2026-09-28 lewat
        // 8 test DEAC yang gagal). Relasi yang di-load di sini dilepas lagi,
        // yang sudah ter-load sebelumnya dibiarkan.
        $loadedBefore = array_keys($this->getRelations());

        /** @var CustomerValidationService $service */
        $service = app(CustomerValidationService::class);
        $result = $service->validate($this);

        foreach (array_diff(array_keys($this->getRelations()), $loadedBefore) as $relation) {
            $this->unsetRelation($relation);
        }

        $newStatus = $result['completeness_status'];

        if ($this->data_completeness_status !== $newStatus) {
            $this->updateQuietly(['data_completeness_status' => $newStatus]);
        }
    }

    /**
     * Calculate data completeness using CustomerValidationService.
     *
     * Returns:
     *   percentage        (int)    : 0–100 fill percentage
     *   filled_count      (int)    : number of filled fields
     *   total_count       (int)    : total fields evaluated
     *   missing_required  (array)  : [key => label] of unfilled required fields
     *   missing_optional  (array)  : [key => label] of unfilled optional fields
     *   is_ready_billing  (bool)   : true when all required fields are filled
     *   completeness_status (string): derived status string
     */
    public function dataCompleteness(): array
    {
        /** @var CustomerValidationService $service */
        $service = app(CustomerValidationService::class);

        return $service->validate($this);
    }

    /**
     * Compute the display identifier based on customer status.
     *
     * Sesuai spesifikasi-pop-distribusi-cid.md:
     * - REQ ID murni (RQ######) saat: pending/survey/pemasangan/installed/terminated
     * - CID lengkap saat: aktif + punya distribusi
     * - C00RQ###### saat: aktif tanpa distribusi
     */
    public function getDisplayIdAttribute(): string
    {
        $pop = $this->pop;
        if (! $pop) {
            return $this->customer_code;
        }

        return $pop->resolveDisplayId($this);
    }

    /**
     * Login ID portal pelanggan: `{cid_prefix}00{bare_registration_id}`
     * (docs/api/api-portal-pelanggan/, docs/plan/qr-code/
     * rancangan-qr-pelanggan-final.md §6.6.2) — format SAMA PERSIS dengan
     * `display_id` default pra-aktivasi (`Pop::resolveDisplayId()`, mis.
     * "C00RQ000004"), yang sudah dikenal pelanggan/staff dari halaman detail
     * pelanggan. SENGAJA TIDAK memanggil `resolveDisplayId()` langsung:
     * begitu pelanggan aktif dan CID sungguhan terbit, method itu beralih ke
     * CID asli (segmen POP/distribusi bisa beda) — login ID harus tetap
     * PERMANEN sejak dicetak di kartu saat registrasi, tidak boleh ikut
     * berubah kayak `display_id`. Karena rumus di sini tidak pernah menyentuh
     * kolom `cid`/status, nilainya otomatis stabil selamanya begitu
     * `customer_code` terbentuk — tidak perlu disimpan terpisah/di-freeze.
     *
     * `cid_prefix` dipakai — BUKAN `registration_prefix`. Percobaan pertama
     * (2026-08-24) salah pakai `registration_prefix`: field itu SENGAJA
     * boleh sama di banyak Region (ID_NUMBERING_RULES.md §4, tanpa constraint
     * unique) dan sudah lebih dulu jadi bagian pembentuk `customer_code`
     * sendiri (`Pop::generateRegistrationNumber()`) — hasilnya prefix dobel
     * ("RQ-RQ000004") DAN gak beneran menjamin login_id unik global.
     * `cid_prefix` sebaliknya WAJIB unik per region (`Rule::unique('pops',
     * 'cid_prefix')->where('type', 'cabang')` di PopController), jadi
     * disiplin per branch yang sama tetap kepakai lewat pewarisan POP.
     * Diperbaiki 2026-08-26.
     *
     * Null kalau Region belum punya `cid_prefix` terisi — caller wajib
     * menangani null.
     */
    public function getPortalLoginIdAttribute(): ?string
    {
        $pop = $this->pop;
        if (! $pop || ! $pop->cid_prefix) {
            return null;
        }

        return sprintf('%s00%s', $pop->cid_prefix, $pop->extractBareRegistrationId($this->customer_code));
    }

    /**
     * Get the label type for the display ID.
     * Returns 'REQ ID', 'CID', or 'ID' depending on the customer's status.
     */
    public function getDisplayIdLabelAttribute(): string
    {
        $status = strtolower((string) ($this->status ?? ''));

        $bareStatuses = ['terminated', 'pending', 'waiting_survey', 'surveyed', 'waiting_installation', 'installed'];
        if (in_array($status, $bareStatuses, true)) {
            return 'REQ ID';
        }

        if (in_array($status, ['active', 'suspended'], true)) {
            // Sejajarkan dengan Pop::resolveDisplayId(): yang menentukan ini
            // CID-nya sudah ada atau belum, BUKAN distribution_id. Pelanggan
            // legacy ber-CID "XX" (distribusi tak diketahui) tetap menampilkan
            // CID, jadi labelnya juga harus "CID" — bukan "ID".
            if ($this->cid) {
                return 'CID';
            }

            return 'ID';
        }

        return 'ID';
    }

    /**
     * Get a clean formatted address without duplicated parts.
     * Removes duplicate segments like village/district if they are already in the string.
     */
    public function getCleanAddressAttribute(): string
    {
        $address = $this->address ?? '';

        // Pilihan B (rancangan §2.6): accessor TIDAK boleh memicu query tersembunyi.
        // Dulu membaca $this->village/district/city langsung — kalau relasinya tak
        // di-eager-load, itu 3 query per pemanggilan, dan accessor terlihat seperti
        // properti biasa di Blade sehingga jebakan ini menyebar diam-diam.
        //
        // Sekarang hanya membaca relasi yang SUDAH dimuat. Di bawah
        // preventLazyLoading (dev/test) ini tidak pernah melempar; di produksi
        // tidak pernah jadi query siluman. Kalau pemanggil lupa eager-load, alamat
        // mentah dikembalikan apa adanya — degradasi anggun, bukan N+1 senyap.
        // customer_addresses menyimpan village/district/city sebagai STRING; itu
        // dipakai sebagai sumber utama bila relasinya dimuat, relasi id→name jadi
        // cadangan.
        $addr = $this->relationLoaded('customerAddress') ? $this->customerAddress : null;

        $village = ($addr?->village)
            ?: ($this->relationLoaded('village') ? $this->village?->name : null);
        $district = ($addr?->district)
            ?: ($this->relationLoaded('district') ? $this->district?->name : null);
        $city = ($addr?->city)
            ?: ($this->relationLoaded('city') ? $this->city?->name : null);

        $parts = array_map('trim', explode(',', $address));

        $removables = array_filter([
            strtolower($village ?? ''),
            strtolower($district ?? ''),
            strtolower($city ?? ''),
        ]);

        while (! empty($parts)) {
            $lastPart = strtolower(end($parts));
            $cleanLastPart = trim(str_replace(['desa ', 'kec. ', 'kecamatan ', 'kab. ', 'kabupaten ', 'kota ', 'kelurahan '], '', $lastPart));

            if (in_array($cleanLastPart, $removables, true) || in_array($lastPart, $removables, true)) {
                array_pop($parts);
            } else {
                break;
            }
        }

        if ($village) {
            $parts[] = $village;
        }
        if ($district) {
            $parts[] = $district;
        }
        if ($city) {
            $parts[] = $city;
        }

        return empty($parts) ? '—' : implode(', ', array_filter($parts));
    }

    /**
     * Determine workflow stages progress.
     */
    public function workflowProgress(): array
    {
        $status = strtolower($this->status);

        $stages = [
            'registrasi' => ['label' => 'R', 'name' => 'Registrasi', 'status' => 'completed', 'color' => 'bg-green-500 dark:bg-green-600'],
            'survey' => ['label' => 'S', 'name' => 'Survey', 'status' => 'pending', 'color' => 'bg-slate-200 dark:bg-slate-700 text-slate-400 dark:text-slate-500'],
            'pemasangan' => ['label' => 'P', 'name' => 'Pemasangan', 'status' => 'pending', 'color' => 'bg-slate-200 dark:bg-slate-700 text-slate-400 dark:text-slate-500'],
            'uji' => ['label' => 'U', 'name' => 'Uji Layanan', 'status' => 'pending', 'color' => 'bg-slate-200 dark:bg-slate-700 text-slate-400 dark:text-slate-500'],
            'aktivasi' => ['label' => 'A', 'name' => 'Aktivasi', 'status' => 'pending', 'color' => 'bg-slate-200 dark:bg-slate-700 text-slate-400 dark:text-slate-500'],
        ];

        $completedStatuses = ['active', 'suspended', 'terminated'];

        // Survey
        if (in_array($status, ['surveyed', 'waiting_installation', 'installed', ...$completedStatuses])) {
            $stages['survey'] = ['label' => 'S', 'name' => 'Survey', 'status' => 'completed', 'color' => 'bg-green-500 dark:bg-green-600 text-white'];
        } elseif ($status === 'waiting_survey') {
            $stages['survey'] = ['label' => 'S', 'name' => 'Survey', 'status' => 'in_progress', 'color' => 'bg-amber-500 dark:bg-amber-600 text-white animate-pulse'];
        }

        // Pemasangan (Instalasi) & Uji Layanan
        if (in_array($status, ['installed', ...$completedStatuses])) {
            $stages['pemasangan'] = ['label' => 'P', 'name' => 'Pemasangan', 'status' => 'completed', 'color' => 'bg-green-500 dark:bg-green-600 text-white'];
            $stages['uji'] = ['label' => 'U', 'name' => 'Uji Layanan', 'status' => 'completed', 'color' => 'bg-green-500 dark:bg-green-600 text-white'];
        } elseif ($status === 'waiting_installation') {
            $stages['pemasangan'] = ['label' => 'P', 'name' => 'Pemasangan', 'status' => 'in_progress', 'color' => 'bg-amber-500 dark:bg-amber-600 text-white animate-pulse'];
        }

        // Aktivasi
        if (in_array($status, ['active', 'suspended'])) {
            $stages['aktivasi'] = ['label' => 'A', 'name' => 'Aktivasi', 'status' => 'completed', 'color' => $status === 'suspended' ? 'bg-amber-500 dark:bg-amber-600 text-white' : 'bg-green-500 dark:bg-green-600 text-white'];
        } elseif ($status === 'terminated') {
            $stages['aktivasi'] = ['label' => 'A', 'name' => 'Aktivasi', 'status' => 'terminated', 'color' => 'bg-red-500 dark:bg-red-600 text-white'];
        } elseif ($status === 'installed') {
            $stages['aktivasi'] = ['label' => 'A', 'name' => 'Aktivasi', 'status' => 'in_progress', 'color' => 'bg-amber-500 dark:bg-amber-600 text-white animate-pulse'];
        }

        return $stages;
    }
}
