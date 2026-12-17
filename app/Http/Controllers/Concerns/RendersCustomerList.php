<?php

namespace App\Http\Controllers\Concerns;

use App\Enums\InvoiceStatus;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\CustomerTerminationReason;
use App\Models\District;
use App\Models\FopTask;
use App\Models\InternetPackage;
use App\Models\Invoice;
use App\Models\Pop;
use App\Models\SubscriptionStatus;
use App\Models\User;
use App\Models\Village;
use App\Services\CustomerListColumnService;
use App\Services\DeviceRetrievalReviewService;
use App\Support\LikeSearch;
use App\Support\PhoneSearch;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Query builder + render bersama untuk TIGA halaman daftar pelanggan yang
 * beda route, beda permission, beda view: List Data Pelanggan
 * (`customers.view`), List Pelanggan Putus (`customers.terminated.view`), dan
 * List Pelanggan Gagal (`customers.failed.view`).
 *
 * Ditaruh di trait, BUKAN di CustomerController, supaya
 * CustomerTerminatedController/CustomerFailedController tidak perlu extend
 * CustomerController cuma demi satu method: extend berarti dua controller
 * halaman-daftar ikut mewarisi ~3700 baris method tulis (store/update/destroy/
 * import/aktivasi) yang sama sekali bukan urusannya. Sekarang keduanya extend
 * Controller biasa dan cuma menarik apa yang dipakai.
 *
 * $forcedStatusGroup dikunci dari controller (bukan dari query string) supaya
 * grup tidak bisa "dipaksa ganti" lewat URL di route yang permission-nya beda.
 */
trait RendersCustomerList
{
    protected function renderCustomerList(
        Request $request,
        ?string $forcedStatusGroup = null,
        string $view = 'customers.index'
    ): View {
        $search = LikeSearch::sanitize((string) $request->query('search', ''));
        $statusGroup = $forcedStatusGroup ?? trim((string) $request->query('status_group', ''));
        // Default to empty string '' (Semua active & suspend) if not specified
        $status = $request->query('status', '');
        // Fase 5.4 — filter wilayah multi-pilih (dropdown Kecamatan + Desa).
        // Terima district_id[]/village_id[] (array) maupun tunggal (kompat lama).
        $districtIds = array_values(array_filter(
            (array) $request->query('district_id', []),
            fn ($v) => $v !== '' && $v !== null
        ));
        $villageIds = array_values(array_filter(
            (array) $request->query('village_id', []),
            fn ($v) => $v !== '' && $v !== null
        ));
        $packageId = $request->query('package_id', '');
        // Fase 5.4b — filter Region multi (dropdown Region + POP).
        // pop_id[] = region (customers.pop_id), mini_pop_id[] = POP (OLT).
        $popIds = array_values(array_filter(
            (array) $request->query('pop_id', []),
            fn ($v) => $v !== '' && $v !== null
        ));
        $miniPopIds = array_values(array_filter(
            (array) $request->query('mini_pop_id', []),
            fn ($v) => $v !== '' && $v !== null
        ));
        $completenessStatus = $request->query('completeness_status', '');
        $collectorId = $request->query('collector_id', '');
        // Filter Pelaku Input — 'legacy' = baris migrasi (registered_by_name
        // terisi, created_by kosong), angka = user tertentu via created_by.
        $actorId = $request->query('actor_id', '');
        // Filter alasan putus (ADHOC-69) — cuma bermakna di List Putus, tapi
        // aman dibaca di halaman lain (query string diabaikan kalau
        // statusGroup != 'terminated', lihat blok filter di bawah).
        $terminationReasonId = $request->query('termination_reason_id', '');
        $sort = $request->query('sort', '');
        $dir = strtolower((string) $request->query('dir', '')) === 'desc' ? 'desc' : 'asc';

        // Kolom kustom + sort header HANYA di List Pelanggan utama (grup
        // kosong). Survey/Verifikasi tetap kolom tetap (K3 rancangan), dan
        // Putus/Gagal punya view sendiri yang tak memakai $columns.
        $columnService = app(CustomerListColumnService::class);
        $customizable = $statusGroup === '';
        $columns = $customizable
            ? $columnService->columnsFor($request->user())
            : $columnService->defaultColumns();

        // Fase 5.6 — batasi kolom yang ditarik untuk daftar (G/row bloat).
        // `customers` punya ~45 kolom termasuk banyak yang TIDAK dipakai di list
        // (teknis: ont_sn/odp/olt/vlan; foto rumah/kontrak; npwp/
        // company; lat/long; kontrak/diskon/pajak; sales/agent/referral). Select
        // hanya yang dirender + accessor (display_id butuh cid/customer_code/
        // distribution_id/status + relasi) + FK untuk eager load. FK WAJIB ikut,
        // kalau tidak relasi belongsTo-nya gagal dimuat.
        //
        // Pengecualian: kolom yang dibaca CustomerValidationService::isFieldFilled()
        // (latitude/longitude/ont_sn/odp_code/olt_code/vlan_id) WAJIB ikut.
        // Tiap baris memanggil dataCompleteness() untuk kolom Berkas — tanpa
        // kolom ini nilainya null di list, sehingga persen kelengkapan di list
        // lebih rendah dari halaman Detail untuk pelanggan yang sama.
        //
        // `customerTechnicalDetail` + `person` juga wajib di-eager-load karena
        // alasan yang sama: validate() melakukan loadMissing() ke keduanya, jadi
        // kalau tidak dimuat di sini, tiap baris menembak 2 query sendiri (N+1,
        // ketahuan dari audit Lighthouse 2026-11-24). Penjaga:
        // ListPelangganQueryTidakBertambahPerBarisTest.
        $query = Customer::query()
            ->applyUserScope()
            ->select([
                'id', 'person_id',
                'customer_code', 'old_customer_id', 'old_request_id', 'cid',
                'full_name', 'primary_phone', 'email', 'identity_number', 'gender',
                'status', 'data_completeness_status', 'registration_date',
                'rejected_at', 'terminated_at', 'address',
                'latitude', 'longitude', 'ont_sn', 'odp_code', 'olt_code', 'vlan_id',
                'pop_id', 'distribution_id', 'mini_pop_id', 'collector_id',
                'city_id', 'district_id', 'village_id', 'internet_package_id',
                'sales_user_id', 'termination_reason_id', 'termination_note',
                'registered_by_name', 'created_by',
                'created_at', 'updated_at',
            ])
            ->with(['city', 'district', 'village', 'internetPackage', 'subscriptionStatus', 'pop', 'distribution', 'customerAddress', 'customerService', 'customerDevice', 'customerTechnicalDetail', 'person', 'latestInvoice', 'latestPayment', 'collector:id,name']);

        // Relasi tambahan hanya dimuat kalau kolomnya sedang tampil — user
        // dengan kolom default tidak menanggung query ekstra.
        foreach ($columns as $column) {
            if (isset($column['with'])) {
                $query->with($column['with']);
            }
        }

        // List Putus (ADHOC-69 & Bug 5) butuh relasi creator (petugas input)
        // dan terminationReason untuk List Putus — dipisah supaya query List
        // Data Pelanggan biasa tidak ikut menanggung eager-load yang percuma.
        if ($statusGroup === 'terminated') {
            $query->with([
                'creator:id,name',
                'terminationReason:id,name',
            ]);
        }

        // Search filter — Fase 5.3. Diarahkan per BENTUK input, bukan LIKE '%x%'
        // di 8 kolom sekaligus (yang memaksa full scan tiap ketik):
        //  - ada '@'  → email (identifier, prefix)
        //  - ada digit → customer_code/old_customer_id/old_request_id → PREFIX
        //    'x%' (sargable, pakai index)
        //  - CID/HP/NIK substring '%x%' — sering dicari dari potongan tengah
        //    atau buntut (mis. "0004" dari CID "C1X4ARQ000004", 4 digit
        //    terakhir HP/NIK), bukan dari awal string
        //  - selainnya → nama → substring '%x%' (nama memang butuh potongan tengah,
        //                cuma 1 kolom, jauh lebih murah dari 8-kolom OR)
        // Konsekuensi UX yang disengaja: query nama tidak lagi mencocokkan kode,
        // dan sebaliknya — orang mencari BY nama ATAU BY kode, bukan campur.
        //
        // Pengecualian (bug 2026-11-20, laporan user): nama pelanggan Bisnis
        // lazim mengandung digit (nama usaha/kode region) TAPI tetap nama
        // biasa, bukan kode — kode/CID/HP/NIK tidak pernah mengandung spasi.
        // Search berspasi + berdigit ("Testing110 Bisnis") dulu ikut
        // ke-reroute ke branch kode (semua kolom kosong → 0 hasil, pelanggan
        // lenyap dari List Pelanggan padahal tetap tampil di List Pelanggan
        // Bisnis yang selalu mencari nama). Kode murni (customer_code/CID/
        // HP/NIK) tidak pernah ada spasi, jadi gate ini aman buat kontrak
        // lama (lihat `test_query_berdigit_tidak_mencocokkan_nama`, "007"
        // satu token tetap ke branch kode).
        //
        // Pencarian toleran (docs/plan/rancangan-algoritma-bantu-risiko-rendah.md §2):
        //  - HP dicocokkan lewat INTI nomor (PhoneSearch::core) supaya `0812…`
        //    menemukan `62812…` dsb. — format HP tersimpan tidak seragam dan
        //    SENGAJA tidak dinormalisasi. Nomor yang diketik berspasi/strip
        //    ("+62 812-345…") juga masuk branch kode lewat inti ini; nama usaha
        //    berdigit ("Testing110 Bisnis") tetap aman karena ada hurufnya
        //    sehingga intinya null.
        //  - Nama dicocokkan per kata (AND, urutan bebas): "fitri yuni" menemukan
        //    "Masudah Yuni Fitri". Kata < 2 huruf dibuang (terlalu luas).
        if ($search !== '') {
            $phoneCore = PhoneSearch::core($search);

            $query->where(function ($q) use ($search, $phoneCore) {
                if (str_contains($search, '@')) {
                    $q->where('email', 'like', "{$search}%");
                } elseif ($phoneCore !== null || (preg_match('/\d/', $search) && ! str_contains($search, ' '))) {
                    $q->where('customer_code', 'like', "{$search}%")
                        ->orWhere('cid', 'like', "%{$search}%")
                        ->orWhere('old_customer_id', 'like', "{$search}%")
                        ->orWhere('old_request_id', 'like', "{$search}%")
                        ->orWhere('primary_phone', 'like', "%{$search}%")
                        ->orWhere('identity_number', 'like', "%{$search}%");

                    if ($phoneCore !== null) {
                        $q->orWhere('primary_phone', 'like', "%{$phoneCore}%");
                    }
                } else {
                    $words = array_slice(array_values(array_filter(
                        preg_split('/\s+/', $search) ?: [],
                        fn (string $word): bool => mb_strlen($word) >= 2,
                    )), 0, 4);

                    if ($words === []) {
                        $q->where('full_name', 'like', "%{$search}%");
                    }

                    foreach ($words as $word) {
                        $q->where('full_name', 'like', "%{$word}%");
                    }
                }
            });
        }

        // Status filter
        if ($status !== '') {
            $query->where('status', $status);
        } elseif ($statusGroup !== '') {
            $statuses = match ($statusGroup) {
                // Fase survey s/d siap-pemasangan. Semua status antara sengaja
                // masuk sini: tanpa ini `survey_in_progress` & `waiting_acc` gak
                // dipetakan ke grup mana pun DAN bukan default (active/suspended),
                // jadi pelanggan yang lagi diproses — atau yang dikembalikan dari
                // "Pelanggan Gagal" ke tahap ini — lenyap dari SEMUA daftar.
                'survey' => ['waiting_survey', 'survey_in_progress', 'surveyed', 'waiting_acc'],
                // Fase pemasangan s/d verifikasi admin. Alasan sama:
                // `installation_in_progress`, `verification_admin`,
                // `revision_installation` dulu invisible di mana-mana.
                'verification' => ['waiting_installation', 'installation_in_progress', 'installed', 'verification_admin', 'revision_installation'],
                'failed' => ['failed', 'rejected', 'gagal'],
                'terminated' => ['terminated', 'putus'],
                default => []
            };
            if (! empty($statuses)) {
                $query->whereIn('status', $statuses);
            }
        } else {
            // Default view shows only active & suspended customers
            $query->whereIn('status', ['active', 'suspended']);
        }

        // District filter (multi)
        if (! empty($districtIds)) {
            $query->whereIn('district_id', $districtIds);
        }

        // Village filter (multi)
        if (! empty($villageIds)) {
            $query->whereIn('village_id', $villageIds);
        }

        // Service package filter
        if ($packageId !== '') {
            $query->where('internet_package_id', $packageId);
        }

        // Region filter (Region multi)
        if (! empty($popIds)) {
            $query->whereIn('pop_id', $popIds);
        }

        // POP filter (multi)
        if (! empty($miniPopIds)) {
            $query->whereIn('mini_pop_id', $miniPopIds);
        }

        // Completeness status filter
        if ($completenessStatus !== '') {
            $query->where('data_completeness_status', $completenessStatus);
        }

        // Kolektor filter — 'none' = belum ada kolektor sama sekali, angka =
        // kolektor tertentu. docs/plan/analisa-billing-tagihan-pembayaran-
        // kolektor.md §B-3 (cara admin lihat "pelanggan ini kolektornya siapa").
        if ($collectorId === 'none') {
            $query->whereNull('collector_id');
        } elseif ($collectorId !== '') {
            $query->where('collector_id', $collectorId);
        }

        // Filter Pelaku Input (aktor yang input/registrasi pelanggan).
        if ($actorId === 'legacy') {
            $query->whereNotNull('registered_by_name');
        } elseif ($actorId !== '') {
            $query->where('created_by', $actorId);
        }

        // Filter & sort alasan putus (ADHOC-69) — di level QUERY (WHERE/ORDER
        // BY), bukan di memori setelah fetch seperti $customer->termination_reason
        // lama (§2.3 rancangan: itu yang bikin filter/sort salah setelah
        // pagination). Cuma berlaku untuk List Putus.
        if ($statusGroup === 'terminated' && $terminationReasonId !== '') {
            $query->where('termination_reason_id', $terminationReasonId);
        }

        if ($statusGroup === 'failed') {
            // Fase 5.1 — urut pakai kolom nyata rejected_at. Versi lama memakai
            // subquery JSON berkorelasi ke audit_logs di ORDER BY (dieksekusi
            // sekali per baris pelanggan, scan+parse JSON) — O(pelanggan ×
            // audit_logs), timeout begitu audit membesar. Kolom diisi di
            // CustomerWorkflowService, import, dan command backfill.
            $query->orderByDesc('rejected_at');
        } elseif ($statusGroup === 'terminated') {
            // Sort by alasan (nama) butuh JOIN — kolom `name` bukan milik
            // `customers`. `select('customers.*', ...)` WAJIB ditambah begitu
            // JOIN dipakai, kalau tidak kolom `name` master ikut nyampur ke
            // hasil select pelanggan (ambigu antar tabel).
            if ($sort === 'alasan') {
                $query->select('customers.*')
                    ->leftJoin('customer_termination_reasons', 'customer_termination_reasons.id', '=', 'customers.termination_reason_id')
                    ->orderBy('customer_termination_reasons.name')
                    ->orderByDesc('customers.terminated_at');
            } else {
                $query->orderByDesc('terminated_at');
            }
        } elseif (! ($customizable && $columnService->applySort($query, $sort, $dir))) {
            $query->orderBy('customer_code', 'asc');
        }

        // Baris per halaman — staf yang memproses ratusan baris lebih butuh
        // melihat banyak sekaligus. Whitelist supaya tidak bisa disetel ke nilai
        // ekstrem lewat query string.
        $perPage = (int) $request->query('per_page', 10);
        if (! in_array($perPage, [10, 25, 50, 100], true)) {
            $perPage = 10;
        }

        $customers = $query->paginate($perPage)->withQueryString();

        // Untuk grup "failed" (Pelanggan Gagal), ambil alasan & tanggal penolakan
        // dari AuditLog transisi terakhir ke status 'rejected' per customer.
        if ($statusGroup === 'failed' && $customers->count() > 0) {
            $customerIds = $customers->pluck('id')->all();
            $rejectLogs = AuditLog::where('auditable_type', Customer::class)
                ->whereIn('auditable_id', $customerIds)
                ->where('module', 'Customer Workflow')
                ->where('action', 'status_transition')
                ->whereJsonContains('new_values->status', 'rejected')
                ->orderByDesc('created_at')
                ->get()
                ->unique('auditable_id')
                ->keyBy('auditable_id');

            foreach ($customers as $customer) {
                $log = $rejectLogs->get($customer->id);
                $note = $log?->new_values['note'] ?? null;
                $customer->reject_reason = $note ? preg_replace('/^Ditolak:\s*/', '', $note) : '-';
                $customer->rejected_at = $log?->created_at;
                $customer->status_before_reject = $log?->old_values['status'] ?? null;
            }
        }

        // Untuk grup "terminated" (Putus Langganan), ambil alasan & tanggal
        // pemutusan dari AuditLog terminate per customer.
        if ($statusGroup === 'terminated' && $customers->count() > 0) {
            $customerIds = $customers->pluck('id')->all();
            $terminateLogs = AuditLog::where('auditable_type', Customer::class)
                ->whereIn('auditable_id', $customerIds)
                ->where('module', 'customers')
                ->where('action', 'terminate')
                ->orderByDesc('created_at')
                ->get()
                ->unique('auditable_id')
                ->keyBy('auditable_id');

            // Badge "Sedang Diproses" (hanya penanda untuk FOP): pelanggan yang
            // task Ambil Alat-nya sudah dibuat tapi belum selesai/dibatalkan.
            // Definisi "belum selesai" SAMA dengan penjaga di
            // CustomerController::retrieveDevice() supaya badge dan penolakan
            // tombol tidak saling bertentangan. Satu kueri untuk seluruh halaman.
            $customersWithOpenRetrieval = FopTask::query()
                ->whereIn('customer_id', $customerIds)
                ->where('category', TaskType::AMBIL_MODEM->value)
                ->whereNotIn('status', [TaskStatus::SELESAI->value, TaskStatus::DIBATALKAN->value])
                ->pluck('customer_id')
                ->flip();

            // Review Penarikan Alat: laporan gagal yang menunggu keputusan FOP
            // → badge "Menunggu Review" dan tombol Ambil Alat disembunyikan
            // (penjaga server-nya di CustomerController::retrieveDevice()).
            $customersAwaitingRetrievalReview = app(DeviceRetrievalReviewService::class)->customerIdsWithPendingReview($customerIds);

            // Kolom Tagihan (ADHOC-105): invoice tak tertagih per pelanggan,
            // satu kueri untuk seluruh halaman (bukan per baris). Halaman ini
            // sudah dibatasi Region scope lewat daftar `$customerIds` di atas.
            $writtenOffByCustomer = Invoice::query()
                ->whereIn('customer_id', $customerIds)
                ->where('invoice_status', InvoiceStatus::TAK_TERTAGIH->value)
                ->orderBy('written_off_at')
                ->orderBy('id')
                ->get()
                ->groupBy('customer_id');

            foreach ($customers as $customer) {
                $customer->tak_tertagih_invoices = $writtenOffByCustomer->get($customer->id, collect());
                $log = $terminateLogs->get($customer->id);
                // ADHOC-69: sumber utama sekarang relasi `terminationReason`
                // (master, bisa di-filter/sort di level query — §2.3
                // rancangan). AuditLog cuma fallback untuk data LAMA yang
                // putus sebelum fitur ini live (`termination_reason_id` NULL
                // — §4.5, sengaja tidak di-backfill).
                $customer->termination_reason = $customer->terminationReason?->name
                    ?? $log?->new_values['reason']
                    ?? '-';
                $customer->terminated_at = $customer->terminated_at ?? $log?->created_at;
                $customer->device_retrieved_at = $customer->customerDevice?->device_retrieved_at;
                $customer->device_retrieval_in_progress = $customersWithOpenRetrieval->has($customer->id);
                $customer->device_retrieval_waived_at = $customer->customerDevice?->retrieval_waived_at;
                $customer->device_retrieval_review_pending = isset($customersAwaitingRetrievalReview[$customer->id]);
            }
        }

        // Data for filter selects. Fase 5.4 — kecamatan pakai combobox typeahead
        // (/api/wilayah/districts), jadi TIDAK memuat seluruh district. Cuma
        // resolve label kecamatan yang SEDANG terpilih untuk chip awal.
        $selectedDistricts = empty($districtIds)
            ? collect()
            : District::whereIn('id', $districtIds)->orderBy('name')->get(['id', 'name']);
        $selectedVillages = empty($villageIds)
            ? collect()
            : Village::whereIn('id', $villageIds)->with('district:id,name')->orderBy('name')->get(['id', 'name', 'district_id']);
        $packages = InternetPackage::orderBy('name')->get();
        // Fase 5.4b — Region pakai dropdown filter (Region + POP) via endpoint
        // /api/pop/*, jadi TIDAK memuat seluruh Region. Resolve label yang terpilih
        // saja untuk chip awal (tetap lewat forUser → aman scope).
        $selectedCabang = empty($popIds)
            ? collect()
            : Pop::forUser()->whereIn('id', $popIds)->orderBy('name')->get(['id', 'name']);
        $selectedMini = empty($miniPopIds)
            ? collect()
            : Pop::forUser()->whereIn('id', $miniPopIds)->with('parent:id,name')->orderBy('name')->get(['id', 'name', 'parent_id']);
        $subscriptionStatuses = SubscriptionStatus::query()
            ->where('is_active', true)
            ->orderBy('workflow_order')
            ->get();
        $collectorOptions = User::query()
            ->collectors()
            ->orderBy('name')
            ->get(['id', 'name']);
        // Dropdown filter Pelaku Input — cuma user yang PERNAH jadi created_by
        // pelanggan (bukan seluruh user sistem, biar dropdown gak penuh nama
        // yang gak relevan sama sekali ke registrasi pelanggan).
        $actorOptions = User::query()
            ->whereIn('id', Customer::query()->whereNotNull('created_by')->distinct()->pluck('created_by'))
            ->orderBy('name')
            ->get(['id', 'name']);
        // Dropdown filter Alasan Putus (ADHOC-69) — cuma dipakai List Putus,
        // tapi murah untuk di-resolve di halaman lain juga (query kecil).
        $terminationReasonOptions = $statusGroup === 'terminated'
            ? CustomerTerminationReason::orderBy('name')->get(['id', 'name'])
            : collect();

        // Dropdown alasan Request Putus Langganan di modal Quick Hub List —
        // aturan sama dengan CustomerController::show() (cuma alasan aktif,
        // digerbang permission customers.deactivate yang sama dengan tombolnya).
        $terminationReasons = auth()->user()->hasPermission('customers.deactivate')
            ? CustomerTerminationReason::active()->orderBy('name')->get()
            : collect();

        // Customer count by status (for badge list / submenus)
        $statusCounts = Customer::applyUserScope()->selectRaw('status, count(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status')
            ->toArray();

        // Total is active + suspended customers
        $totalCustomers = ($statusCounts['active'] ?? 0) + ($statusCounts['suspended'] ?? 0);

        // Jumlah tagihan piutang (periode lalu belum lunas) milik pelanggan aktif
        // (untuk summary strip). Bukan `due_date < now()` — lihat Invoice::scopePiutang().
        $overdueCount = Invoice::whereHas('customer', function ($q) {
            $q->applyUserScope()->where('status', 'active');
        })
            ->piutang()
            ->count();

        return view($view, compact(
            'customers',
            'selectedDistricts',
            'selectedVillages',
            'selectedCabang',
            'selectedMini',
            'packages',
            'statusCounts',
            'totalCustomers',
            'overdueCount',
            'subscriptionStatuses',
            'search',
            'status',
            'statusGroup',
            'districtIds',
            'villageIds',
            'packageId',
            'popIds',
            'miniPopIds',
            'completenessStatus',
            'collectorId',
            'collectorOptions',
            'actorId',
            'actorOptions',
            'terminationReasonId',
            'terminationReasonOptions',
            'terminationReasons',
            'sort',
            'dir',
            'columns',
            'customizable'
        ));
    }
}
