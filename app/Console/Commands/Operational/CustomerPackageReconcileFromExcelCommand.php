<?php

namespace App\Console\Commands\Operational;

use App\Console\Commands\Concerns\ParsesLegacySqlDump;
use App\Enums\InvoiceType;
use App\Enums\WorkflowTransition;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\CustomerService;
use App\Models\CustomerStatusLog;
use App\Models\CustomerTerminationReason;
use App\Models\InternetPackage;
use App\Models\Invoice;
use App\Models\PackageCategory;
use App\Models\Pop;
use App\Models\RevenueCategory;
use App\Models\RevenueSubcategory;
use App\Models\User;
use App\Models\Village;
use App\Services\CustomerTerminationService;
use App\Services\CustomerWorkflowService;
use App\Services\InvoiceItemBuilder;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\SimpleExcel\SimpleExcelReader;
use Throwable;

class CustomerPackageReconcileFromExcelCommand extends Command
{
    use ParsesLegacySqlDump;

    /**
     * Generalisasi dari command satu-off `app:sambit-okt2026-reconcile`
     * (dibuat 2026-11-02 utk region Sambit) — dirubah per permintaan user
     * biar bisa dipakai region mana pun yang punya rekap Excel manual
     * kolektor dengan format serupa. Fokus utama Data Pelanggan & Paket
     * (+harga layanan yang ikut nempel ke paket), DAN ikut membetulkan
     * invoice BULANAN yang belum dibayar sama sekali kalau kena generate
     * duluan (scheduler) pakai harga yang belum dibetulkan — SATU command,
     * supaya end user tidak perlu jalanin command kedua terpisah buat itu
     * (dulu ada `app:correct-stale-monthly-invoices` sendiri, DIGABUNG ke
     * sini 2026-11-02 atas permintaan user: "1 command aja biar semuanya
     * teratasi"). Kolom "Collector" di Excel SENGAJA tidak pernah dipetakan
     * ke field apa pun — belum ada keputusan soal pemetaannya ke user/
     * kolektor sistem, jangan ditambahkan sampai ada keputusan eksplisit.
     * Invoice yang SUDAH kena bayar sebagian/lunas TIDAK PERNAH disentuh —
     * itu butuh keputusan eksplisit beda, bukan backfill otomatis.
     *
     * Setiap region punya kuirk beda (nama ditulis bebas kolektor, duplikat
     * nama, typo kode paket) — SATU set alias/skip/typo-fix tidak akan pas
     * dipakai region lain begitu saja. Daripada hardcode per region di kelas
     * PHP (dan harus bikin file command baru tiap region), konfigurasi itu
     * dipisah ke JSON per region lewat --config, hasil review manual
     * laporan reconcile region itu (JANGAN diisi otomatis dari fuzzy-
     * matching — satu alias salah nempelin harga pelanggan ke orang yang
     * salah). Lihat `docs/database/excel/sambit-okt2026-config.json` sebagai
     * contoh/referensi region Sambit.
     *
     * Root cause harga awal (temuan Sambit, kemungkinan berlaku juga region
     * lain yang sumbernya sama): `monthly_price` hasil migrasi
     * `app:import-legacy-sql` diisi dari `biaya_tagihan.BIAYABULANAN` baris
     * TERAKHIR per request — bisa kecatet promo/diskon/tagihan parsial,
     * bukan harga paket bulanan rutin.
     *
     * `internet_package_id` diganti kalau layanan masih "default" ATAU paket
     * yang terpasang SAAT INI tidak sama HARGA+SPEED dengan paket target
     * hasil resolve KODE Excel di katalog (bukan cuma bandingkan harga, dan
     * bukan cuma bandingkan id baris katalog — lihat komentar di `handle()`
     * utk 2 temuan nyata yang mematahkan diskriminator yang lebih naif).
     * Kalau kode Excel tidak dikenal katalog, fallback ke bandingkan harga
     * paket SAAT INI vs nominal Excel (gak bisa pastikan tier yang benar).
     * Tier yang harga+speed-nya SUDAH sama dengan target TIDAK diganti
     * walau beda id/skema penamaan katalog — cuma churn, bukan perbaikan.
     * Nama ambigu (>1 atau 0 kandidat persis) dilewati total, dilaporkan —
     * BUTUH keputusan manual, tidak ditebak.
     *
     * SENGAJA tidak lewat `CustomerPackageService::change()` — service itu
     * untuk event upgrade/downgrade LIVE (reprorate invoice periode
     * berjalan), bukan backfill koreksi data migrasi lama. Pola
     * `updateQuietly()` konsisten dengan `FixLegacyBillingBatch2Command`.
     *
     * **`manual_overrides` (2026-11-02, migrasi skala besar >10k pelanggan
     * lintas region):** nama yang GAK BISA dicocokkan otomatis (ambigu, salah
     * ketik parah, atau memang gak ada baris Excel-nya) tetap WAJIB lewat
     * command ini, JANGAN dibetulin manual via tombol "Ganti Paket" di UI.
     * Alasannya BUKAN selera — "Ganti Paket" lewat `CustomerPackageService::
     * change()`, yang MEMANG DIRANCANG reprorate invoice periode berjalan
     * kalau sudah terbit (skema upgrade/downgrade, ADHOC-68). Itu benar untuk
     * event ganti paket SUNGGUHAN, tapi SALAH untuk koreksi data migrasi:
     * pelanggan migrasi TIDAK PERNAH beneran pakai "paket lama" yang salah
     * itu — itu cuma kesalahan data, bukan hari yang beneran dia jalani di
     * paket lama. Mem-prorate koreksi migrasi berarti menagih pelanggan
     * sebagian pakai harga yang gak pernah mereka pakai sungguhan. `handle()`
     * di bawah SENGAJA menerapkan koreksi `manual_overrides` lewat jalur yang
     * SAMA PERSIS dengan baris Excel (`applyCorrection()`, timpa langsung +
     * koreksi invoice stale, TANPA prorate) — supaya migrasi besar yang
     * reviewnya bisa berbulan-bulan (mis. 5.000 pelanggan, 2.000 auto-match
     * Excel + 3.000 sisanya baru kelar direview minggu ke-3, padahal tagihan
     * bulanan sudah terbit duluan di antaranya) tetap aman dari jebakan itu
     * di SEMUA baris, bukan cuma yang auto-match.
     *
     * **`--terminate-missing` (2026-11-05, opt-in, default OFF):** pelanggan
     * di Pop yang sama tapi TIDAK ADA baris Excel-nya (bukan nama yang
     * di-skip, bukan nama ambigu, bukan yang dikoreksi lewat
     * `manual_overrides`) dianggap sudah putus langganan — rekap Excel
     * kolektor jadi sumber kebenaran TERBARU, bukan cuma buat koreksi
     * harga/paket. Jalan lewat `CustomerTerminationService::terminate()`,
     * jalur resmi YANG SAMA dengan form "Request Putus Langganan" di UI —
     * BUKAN update status manual di sini, supaya audit log, invariant
     * `terminated_at`, dan state machine `WorkflowTransition` tetap
     * terjaga. Status alat "Modem belum diambil" TIDAK PERNAH field
     * tersendiri yang perlu diisi manual — begitu pelanggan baru pertama
     * kali di-terminate, `customer_devices.device_retrieved_at` otomatis
     * tetap NULL (belum ada task AMBIL_MODEM yang selesai), jadi tombol
     * "Ambil Alat" otomatis muncul di List Putus Langganan tanpa command
     * ini perlu menyentuhnya sama sekali.
     *
     * **Kolom `CID` (opsional, 2026-11-10, kasus Caruban):** kalau Excel
     * punya kolom `CID`, itu jadi kunci pencarian pelanggan UTAMA per baris
     * (satu CID = satu pelanggan pasti). Nama cuma fallback kalau kolom CID
     * kosong di baris itu ATAU CID-nya gak ketemu di Pop ini — supaya Excel
     * kolektor lama tanpa kolom CID (Sambit) tetap jalan apa adanya.
     *
     * Alasan putus (`termination_reason_id`) SENGAJA bukan opsi — command
     * `firstOrCreate()` satu baris master alasan tetap bernama konstan
     * (lihat `TERMINATION_REASON_NAME`) kalau belum ada, lalu selalu pakai
     * itu. Idempotent lintas cabang/environment; admin tetap bebas kelola
     * baris ini normal lewat UI Master Alasan Putus Langganan sesudahnya.
     * `penalty_amount` SELALU 0 — ini batch koreksi data, bukan keputusan
     * denda per pelanggan (beda dari form UI yang wajib diisi admin).
     *
     * `--actor-id` wajib kalau `--terminate-missing` — console command
     * tidak punya `Auth::user()`, dan `AuditLog`/`CustomerTerminationService`
     * butuh user id pelaku yang valid.
     *
     * **`manual_terminate_cids` (2026-11-21, kasus Siman):** list CID di
     * config — putus langganan paksa walau baris Excel-nya ADA (kebalikan
     * `--terminate-missing`, yang justru mempercayai Excel sebagai sumber
     * kebenaran terbaru). Temuan nyata Siman: rekap kolektor bisa punya
     * baris aktif basi buat pelanggan yang admin TAHU dari lapangan sudah
     * putus — kolektor belum coret dari sheet. Daftar ini WAJIB hasil
     * review manual, bukan ditebak. Jalan lewat `terminateCandidate()`,
     * jalur `CustomerTerminationService::terminate()` yang SAMA dengan
     * `--terminate-missing` — juga butuh `--actor-id`, independen dari flag
     * `--terminate-missing` (gak perlu diaktifkan bareng).
     *
     * **`--rekap-date` + `keep_cids` (2026-11-23, kasus Siman):** reconcile
     * Siman NOV 2026 memutus 128 pelanggan "tidak ditemukan di rekap", dua
     * jenis di antaranya SALAH: (1) 17 pasang baru 3–19 Nov — rekap kolektor
     * disusun sebelum mereka aktif, jadi wajar belum ada barisnya; (2)
     * pelanggan yang memang ditagih di luar rekap kolektor (mis. "Kos The
     * Cozy" D1X6CRQ001247, pelanggan bisnis). `--rekap-date` WAJIB bareng
     * `--terminate-missing` (bukan opsional — lupa ngisi = pasang baru ikut
     * putus lagi): layanan dengan `activation_date` > tanggal itu dilewati.
     * `keep_cids` di config = daftar CID hasil review manual yang tidak
     * pernah diputus `--terminate-missing`. Keduanya cuma melindungi dari
     * deteksi otomatis — `manual_terminate_cids` tetap menang karena itu
     * keputusan eksplisit admin.
     *
     * **`--legacy-sql` + `empty_code_price_map` + `cid_fixes` (2026-12-03,
     * kasus Caruban):** audit 3 arah Caruban (dump legacy × Excel NOV × DB)
     * menemukan reconcile Excel saja tidak cukup. Pembagian sumber kebenaran
     * keputusan user: **identitas (Nama, CID, Desa) = legacy; Paket + Harga =
     * Excel.** (1) 188 pelanggan desanya salah — kolom DESA legacy kosong,
     * migrasi jatuh ke nama kecamatan, padahal `IDWILAYAH` → `tb_alamat`
     * jelas menunjuk desanya. `--legacy-sql` mengembalikan desa ke versi
     * legacy (desa yang tidak ada di master wilayah DILAPORKAN, tidak
     * dibuat), dan melaporkan nama sistem yang beda dari legacy (tidak
     * ditimpa — nama sistem sudah dirapikan kapitalisasinya). (2) 26 baris
     * Excel kolom kode paketnya kosong; dulu paket legacy hasil tabrakan
     * kode `PK0000xx` lintas region ("100k Up to 10M") tertinggal.
     * `empty_code_price_map` = peta harga → kode paket hasil review. (3) CID
     * Excel salah tulis ("suyanto peting" pakai CID milik Sudji Pendot).
     * `cid_fixes` = nama Excel → CID benar, hasil cek ke legacy — CID dari
     * peta ini dipercaya tanpa sanity check nama, karena SUDAH direview.
     *
     * **`reactivate_cids` (2026-12-12, kasus Slahung):** kebalikan
     * `manual_terminate_cids` — daftar CID yang admin KONFIRMASI masih aktif
     * walau legacy mencatatnya PUTUS/GAGAL (namanya tetap ditagih di rekap
     * kolektor Nov 2026). Temuan nyata: 6 pelanggan Slahung masuk sebagai
     * `terminated`/`waiting_installation` dengan `cid` NULL karena status
     * legacy-nya PUTUS, padahal jelas masih berlangganan — CID NULL juga
     * sebabnya mereka tidak pernah ketemu saat dicari per CID.
     * `terminated`/`suspended` lewat jalur resmi state machine
     * (`CustomerWorkflowService::transition()` → ACTIVE, sama dengan tombol
     * "Langganan Lagi"). Status lain yang state machine-nya tidak punya
     * jalur langsung ke ACTIVE (`waiting_installation`, `rejected`, dst.)
     * dikoreksi langsung + audit `reactivate_migrated_stuck` — pola yang
     * SAMA dengan koreksi manual pelanggan migrasi yang tertahan
     * (audit 2026-12-11, customer 1799). CID dari config ditulis eksplisit
     * (bukan hasil generate ulang) supaya tetap sama dengan rekap Excel.
     * Daftar ini WAJIB hasil review admin, bukan ditebak.
     */
    private const TERMINATION_REASON_NAME = 'Rekonsiliasi Data Excel';

    /** Tanggal putus yang dicatat di `terminated_at` — lihat validasi di handle(). */
    private ?Carbon $terminatedAt = null;

    /** Config `package_by_excel_price` — lihat resolvePackageByFamilyAndPrice(). */
    private bool $packageByExcelPrice = false;

    /** Config `package_by_price_fallback` — lihat resolveHomePackageByPrice(). */
    private bool $packageByPriceFallback = false;

    /** Config `reactivate_cids` — lihat blok `reactivate_cids` di docblock kelas. */
    private array $reactivateCids = [];

    protected $signature = 'app:customer-package-reconcile-excel
                        {file : Path Excel sumber (relatif ke base_path, atau absolut)}
                        {--pop-id= : ID Pop tujuan. Wajib kalau nama Pop ambigu/tidak diisi --pop-name}
                        {--pop-name= : Nama Pop tujuan, alternatif --pop-id}
                        {--config= : Path JSON alias/skip/typo-fix/manual_overrides khusus region ini (opsional, lihat contoh docs/database/excel/sambit-okt2026-config.json)}
                        {--terminate-missing : Putus langganan pelanggan di Pop ini yang TIDAK ada baris Excel-nya (opt-in, default OFF)}
                        {--rekap-date= : Tanggal rekap Excel disusun (Y-m-d), wajib kalau --terminate-missing. Pelanggan yang aktif SETELAH tanggal ini tidak diputus}
                        {--actor-id= : User id pelaku, wajib kalau --terminate-missing (dicatat di audit log)}
                        {--terminated-at= : Tanggal putus (Y-m-d) yang dicatat di terminated_at. Default = --rekap-date; wajib diisi salah satunya kalau ada pelanggan yang akan diputus}
                        {--legacy-sql= : Dump SQL legacy region ini (mis. docs/database/caru_db_caruban.sql) — identitas Nama/CID/Desa dicek ke legacy, desa dikoreksi}
                        {--apply : Tulis perubahan ke database. Tanpa flag ini cuma dry-run (tampilkan diff)}';

    // php artisan app:customer-package-reconcile-excel "docs/database/excel/OKT_sambit_Tagihan Sambit Oktober 2026.xlsx" --pop-name=Sambit --config=docs/database/excel/sambit-okt2026-config.json --apply
    protected $description = 'Koreksi monthly_price & paket pelanggan satu Pop sesuai rekap Excel kolektor (dry-run default, Data Pelanggan & Paket SAJA — bukan Tagihan)';

    public function handle(): int
    {
        $pop = $this->resolvePop();
        if (! $pop) {
            $this->error('Pop tidak ditemukan. Isi --pop-id atau --pop-name.');

            return self::FAILURE;
        }

        $filePath = $this->argument('file');
        $fullPath = str_starts_with($filePath, '/') ? $filePath : base_path($filePath);

        if (! file_exists($fullPath)) {
            $this->error("File Excel tidak ditemukan: {$fullPath}");

            return self::FAILURE;
        }

        [$nameAliases, $skipNames, $typoFixes, $manualOverrides, $manualTerminateCids, $keepCids, $emptyCodePriceMap, $cidFixes] = $this->loadConfig();
        if ($nameAliases === null) {
            return self::FAILURE;
        }

        // Dibaca SEBELUM apa pun ditulis — dump rusak/tidak ketemu harus
        // menggagalkan command, bukan meninggalkan koreksi paket setengah jalan.
        $legacyIdentities = null;
        if ($this->option('legacy-sql')) {
            $legacyIdentities = $this->loadLegacyIdentities((string) $this->option('legacy-sql'));
            if ($legacyIdentities === null) {
                return self::FAILURE;
            }
        }

        $terminateMissing = (bool) $this->option('terminate-missing');
        $rekapDate = null;
        if ($terminateMissing) {
            $rawRekapDate = (string) $this->option('rekap-date');
            $rekapDate = \DateTimeImmutable::createFromFormat('!Y-m-d', $rawRekapDate);
            if (! $rekapDate || $rekapDate->format('Y-m-d') !== $rawRekapDate) {
                $this->error('--terminate-missing butuh --rekap-date=YYYY-MM-DD (tanggal rekap Excel disusun) — pelanggan yang aktif setelah tanggal itu tidak boleh ikut diputus.');

                return self::FAILURE;
            }
            $rekapDate = $rekapDate->format('Y-m-d');
        }
        $deactivationRows = $this->readDeactivationSheet($fullPath);

        // CID yang masuk dua daftar sekaligus = konflik keputusan (putus vs
        // aktifkan). Ditolak di awal, bukan diam-diam dimenangkan salah satu.
        $terminateReactivateConflict = array_values(array_intersect(
            $this->reactivateCids,
            array_keys($manualTerminateCids),
        ));
        if ($terminateReactivateConflict !== []) {
            $this->error('CID berikut ada di manual_terminate_cids DAN reactivate_cids — tidak bisa diputus sekaligus diaktifkan: '.implode(', ', $terminateReactivateConflict));

            return self::FAILURE;
        }

        $actor = null;
        if ($terminateMissing || $manualTerminateCids !== [] || $deactivationRows !== [] || $this->reactivateCids !== []) {
            $actorId = $this->option('actor-id');
            $actor = $actorId ? User::find((int) $actorId) : null;
            if (! $actor) {
                $this->error('--terminate-missing / manual_terminate_cids / reactivate_cids / sheet DEAKTIVASI butuh --actor-id yang valid (user id pelaku, dicatat di audit log).');

                return self::FAILURE;
            }

            // Tanggal putus WAJIB eksplisit (2026-12-01). Dulu terminated_at =
            // jam command dijalankan: impor Caruban/Siman pagi hari bikin 129
            // pelanggan "putus Desember" padahal sudah berhenti sebelum rekap
            // November — churn, Laporan CS, & masa tenggang write-off ikut
            // salah. `--rekap-date` jadi default karena maknanya memang
            // "per tanggal ini sudah tidak ada di rekap". Manual/DEAKTIVASI
            // tidak punya tanggal rekap → isi --terminated-at, jangan ditebak.
            // `manual_terminate_cids` boleh membawa tanggal per CID (peta
            // CID → Y-m-d) — tiap pelanggan berhenti di hari berbeda, dan
            // tanggal per CID MENANG atas --terminated-at.
            foreach ($manualTerminateCids as $cid => $date) {
                if ($date !== null && ($error = $this->invalidDateReason($date)) !== null) {
                    $this->error("manual_terminate_cids {$cid}: tanggal \"{$date}\" {$error}.");

                    return self::FAILURE;
                }
            }

            $rawTerminatedAt = (string) ($this->option('terminated-at') ?? '');
            if ($rawTerminatedAt !== '') {
                if (($error = $this->invalidDateReason($rawTerminatedAt)) !== null) {
                    $this->error("--terminated-at \"{$rawTerminatedAt}\" {$error}.");

                    return self::FAILURE;
                }
                $terminatedAtDate = $rawTerminatedAt;
            } else {
                $terminatedAtDate = $rekapDate;
            }

            // Tanggal global cuma wajib kalau ada pelanggan yang TIDAK punya
            // tanggal sendiri: --terminate-missing (sudah dijamin --rekap-date),
            // manual_terminate_cids bentuk daftar, atau sheet DEAKTIVASI.
            $needsGlobalDate = $terminateMissing
                || $deactivationRows !== []
                || in_array(null, $manualTerminateCids, true);

            if ($needsGlobalDate && $terminatedAtDate === null) {
                $this->error('Ada pelanggan yang akan diputus (manual_terminate_cids tanpa tanggal / sheet DEAKTIVASI) tapi tanggal putusnya tidak diketahui — isi --terminated-at=YYYY-MM-DD (tanggal pelanggan benar-benar berhenti, bukan tanggal command dijalankan), atau tulis tanggal per CID di config: "manual_terminate_cids": {"CID": "YYYY-MM-DD"}.');

                return self::FAILURE;
            }

            if ($terminatedAtDate !== null) {
                $this->terminatedAt = Carbon::parse($terminatedAtDate)->startOfDay();
                $this->info("Tanggal putus default: {$terminatedAtDate}");
            }
        }

        $apply = (bool) $this->option('apply');
        $this->info($apply ? 'MODE APPLY — perubahan akan ditulis ke database.' : 'MODE DRY-RUN — tidak ada perubahan ditulis. Jalankan dengan --apply untuk eksekusi.');

        $changed = [];
        $unchanged = 0;
        $skipped = [];
        // Dipakai `--terminate-missing` — siapa pun yang namanya MUNCUL di
        // Excel (walau gagal dikoreksi otomatis: di-skip config, ambigu >1
        // kandidat) dianggap "masih ada" dan TIDAK boleh ikut diputus. Diisi
        // SELAMA loop ini berjalan (lookup-nya dipindah ke atas pengecekan
        // skip_names), bukan cuma dari baris yang berhasil dikoreksi.
        $presentCustomerIds = [];

        // `reactivate_cids` dijalankan SEBELUM loop Excel, bukan sesudah:
        // pelanggan hasil migrasi yang putus tidak punya CID, jadi baris
        // Excel-nya (yang memakai CID Excel) tidak akan pernah ketemu dan
        // koreksi paket/harganya ikut terlewat (kasus nyata Yani Broto:
        // layanan legacy 0 rupiah padahal rekap menagih 100.000). Dengan
        // diaktifkan lebih dulu, CID terisi dan baris Excel-nya diproses
        // normal di loop yang sama.
        $reactivated = [];
        if ($this->reactivateCids !== []) {
            $this->reactivateConfiguredCustomers($pop, $actor, $apply, $skipped, $reactivated);
        }

        foreach (SimpleExcelReader::create($fullPath)->getRows() as $row) {
            // Normalisasi key kolom (trim) SEKALI di sini — temuan nyata
            // region Caruban: header aslinya "Nama Paket " (ADA trailing
            // space), gak pernah match exact-key 'Nama Paket' di bawah,
            // bikin $kodeRaw diam-diam kosong buat SEMUA baris walau
            // datanya jelas ADA. File excel kolektor beda region gak
            // konsisten soal trailing space di header, jangan percaya
            // array_key_exists exact tanpa normalisasi ini lagi.
            $row = array_combine(array_map('trim', array_keys($row)), array_values($row));

            $namaExcel = trim((string) ($row['Nama'] ?? ''));
            // `Harga`/`Nama Paket` adalah nama kolom yang BENERAN jelas
            // (dipakai Caruban & template baru) — diutamakan kalau ADA.
            // `Paket`/`paket` (huruf kecil, nyaris gak kebeda dari `Paket`
            // biasa) nama kolom LAMA peninggalan file Sambit asli, tetap
            // didukung buat file lama yang belum dirapiin. Kalau kolom
            // `Harga` ada tapi isinya bukan harga (misal region nulis ulang
            // header `Paket` jadi teks speed seperti "Up to 25 Mbps"),
            // `Harga` TETAP menang — jangan pernah diam-diam jatuh balik ke
            // `Paket` cuma karena `Harga` kosong/0, itu nyembunyiin
            // kesalahan isi data, bukan masalah nama kolom.
            $nominal = array_key_exists('Harga', $row)
                ? (int) $row['Harga']
                : (int) ($row['Paket'] ?? 0);
            $kodeRaw = trim((string) (array_key_exists('Nama Paket', $row) ? $row['Nama Paket'] : ($row['paket'] ?? '')));
            $cidExcel = trim((string) ($row['CID'] ?? ''));

            if ($namaExcel === '') {
                continue;
            }

            // CID hasil review (`cid_fixes`) menggantikan CID Excel yang salah
            // tulis — termasuk buat baris rusak di bawah, supaya pelanggan
            // yang benar yang dianggap "masih ada".
            $cidFixed = isset($cidFixes[$namaExcel]);
            if ($cidFixed) {
                $cidExcel = (string) $cidFixes[$namaExcel];
            }

            // Baris yang nominalnya kosong/bukan angka DULU dibuang diam-diam
            // di sini — pelanggannya lalu dianggap "tidak ada di Excel" dan
            // ikut diputus `--terminate-missing`. Temuan nyata Siman
            // 2026-11-23: baris "Devy Ratna Ariestasari" kolomnya bergeser
            // (Harga = "pijeran"), pelanggan aktif ikut diputus. Baris rusak
            // TETAP berarti pelanggannya masih di rekap kolektor — tandai
            // hadir, tapi jangan dikoreksi harga/paketnya (data barisnya gak
            // bisa dipercaya), dan laporkan biar dicek manual.
            if ($nominal <= 0) {
                $rusak = $this->findCustomerFromRow($pop, $cidExcel, $nameAliases[$namaExcel] ?? $namaExcel);
                if ($rusak) {
                    $presentCustomerIds[$rusak->id] = true;
                }
                $skipped[] = [$namaExcel, 'baris Excel rusak / Harga kosong atau bukan angka — '.($rusak ? "pelanggan {$rusak->cid} dianggap masih ada (tidak diputus), harga/paket tidak dikoreksi" : 'pelanggannya juga tidak ketemu di sistem').', cek manual'];

                continue;
            }

            // Kolom CID opsional — kalau diisi, jadi kunci pencarian UTAMA
            // (satu CID = satu pelanggan pasti, gak ambigu kayak nama). Nama
            // cuma dipakai fallback kalau kolom CID kosong atau CID-nya gak
            // ketemu di Pop ini (Excel kolektor lama kadang gak punya kolom
            // CID sama sekali — lihat fixture test Sambit yang cuma kirim
            // Nama/Paket/paket, harus tetap jalan seperti sebelumnya).
            // Lookup + presentCustomerIds TETAP dijalankan sebelum cek
            // skip_names (sama seperti nama) — kalau tidak, pelanggan yang
            // di-skip config ikut diputus otomatis oleh --terminate-missing
            // padahal barisnya jelas-jelas ADA di Excel.
            $customer = $cidExcel !== ''
                ? Customer::query()->where('pop_id', $pop->id)->where('cid', $cidExcel)->first()
                : null;

            // Fallback suffix CID (2026-11-21, kasus Siman) — CID Excel bisa
            // pakai skema LAMA (prefix Region/MiniPOP/Distribusi beda dari CID
            // sistem SEKARANG, karena nomenklatur CID migrasi/rename region),
            // tapi nomor urut "RQ+NNNNNN" di buntutnya tetap sama persis.
            // Exact match di atas gagal, coba lagi cuma cocokkan suffix-nya.
            // Kalau suffix ini jatuh ke >1 pelanggan (beda Region/POP
            // kebetulan nomor urut sama), JANGAN ditebak — biarkan gagal,
            // fallback ke pencarian nama di bawah. Sanity check nama
            // (namaCocokLonggar di bawah) tetap wajib jalan buat kasus CID
            // suffix ketemu tapi beneran nyasar ke pelanggan lain.
            if (! $customer && $cidExcel !== '' && preg_match('/RQ\d+$/', $cidExcel, $suffixMatch)) {
                $suffixCandidates = Customer::query()
                    ->where('pop_id', $pop->id)
                    ->where('cid', 'like', '%'.$suffixMatch[0])
                    ->get();

                if ($suffixCandidates->count() === 1) {
                    $customer = $suffixCandidates->first();
                }
            }

            // Alias nama dicek DULUAN (bukan cuma di fallback nama) —
            // temuan nyata: CID bisa match pelanggan yang BENERAN tepat,
            // tapi namanya ketulis beda jauh dari kolektor (typo parah,
            // "rizka ana" vs DB "Rizka Fitri Ana") sampai gak lolos
            // `namaCocokLonggar()` yang cuma toleransi beda format/spasi,
            // bukan typo/singkatan. Reviewer manual yang mastiin itu orang
            // yang sama lewat alias di config, bukan ditebak otomatis.
            $resolvedName = $nameAliases[$namaExcel] ?? $namaExcel;

            // Temuan nyata region Caruban: CID di Excel kolektor bisa off-by-
            // satu/beda segmen distribusi dari CID asli di DB (migrasi lama
            // regenerate CID pakai distribusi SAAT INI, bukan distribusi lama
            // yang ketulis di Excel) — CID yang "ketemu" bisa KEBETULAN jatuh
            // ke pelanggan LAIN yang gak ada hubungannya ("suyanto peting" di
            // Excel punya CID yang justru dipunyai "Sudji Pendot" di DB).
            // Kalau nama Excel (atau alias-nya) vs nama DB gak nyambung SAMA
            // SEKALI, CID ini TIDAK bisa dipercaya — jangan sampai harga/
            // paket pelanggan lain ketimpa cuma gara-gara nomor CID nyasar.
            // Dianggap "CID tidak ketemu" (fallback ke nama di bawah), BUKAN
            // langsung diterima.
            if ($customer && ! $cidFixed && ! $this->namaCocokLonggar($resolvedName, $customer->full_name)) {
                $skipped[] = [$namaExcel, "CID '{$cidExcel}' di Excel ternyata milik pelanggan lain di sistem ('{$customer->full_name}') — nama tidak nyambung sama sekali, dicurigai CID salah/nyasar, perlu dicek manual"];

                continue;
            }

            if ($customer) {
                $presentCustomerIds[$customer->id] = true;

                if (in_array($namaExcel, $skipNames, true)) {
                    $skipped[] = [$namaExcel, 'ditandai skip di config — datanya belum bisa dipercaya, perlu ditelusuri manual dulu'];

                    continue;
                }
            } else {
                $candidates = Customer::query()
                    ->where('pop_id', $pop->id)
                    ->whereRaw('LOWER(TRIM(full_name)) = ?', [mb_strtolower(trim($resolvedName))])
                    ->get();

                foreach ($candidates as $candidate) {
                    $presentCustomerIds[$candidate->id] = true;
                }

                if (in_array($namaExcel, $skipNames, true)) {
                    $skipped[] = [$namaExcel, 'ditandai skip di config — datanya belum bisa dipercaya, perlu ditelusuri manual dulu'];

                    continue;
                }

                if ($candidates->count() !== 1) {
                    $reason = $candidates->count() === 0
                        ? ($cidExcel !== '' ? "CID '{$cidExcel}' tidak ditemukan, dan nama ini juga tidak ditemukan di sistem" : 'nama ini tidak ditemukan di sistem')
                        : "ada {$candidates->count()} pelanggan dengan nama sama di sistem — perlu dicek manual, nama saja tidak cukup unik";
                    $skipped[] = [$namaExcel, $reason];

                    continue;
                }

                $customer = $candidates->first();
            }
            // CID yang punya `manual_overrides` = keputusan eksplisit admin,
            // dikerjakan loop override di bawah. Dulu baris Excel-nya TETAP
            // diproses duluan lalu ditimpa override — paket bolak-balik tiap
            // run dan dry-run gak pernah "0 diubah" (21 pelanggan Caruban
            // Khusus/NetP115, 2026-12-03).
            if ($customer->cid !== null && isset($manualOverrides[$customer->cid])) {
                continue;
            }

            $service = $customer->customerService;

            if (! $service) {
                $skipped[] = [$namaExcel, 'pelanggan ketemu, tapi belum punya data layanan (customer_service) — gak bisa dikoreksi'];

                continue;
            }

            $isDefault = $service->internet_package_id === null
                || mb_strtolower((string) $service->internetPackage?->name) === 'default';

            // Resolve dulu paket target dari KODE Excel (bukan cuma harga) —
            // katalog bisa punya 2 baris harga sama tapi speed/tier beda
            // (temuan nyata: PK000002 "110K Up to 5M" 3Mbps vs NetP110 25Mbps,
            // KEDUANYA 110000 — diskriminator harga-saja salah nyimpulkan tier
            // sudah benar padahal beda tier sama sekali). Kalau kode Excel
            // dikenal katalog, bandingkan ke paket itu lewat HARGA+SPEED, BUKAN
            // id baris katalog — katalog juga punya baris id BEDA tapi
            // harga+speed IDENTIK (mis. "Net198" vs "SPESIAL 200Mbps-198K",
            // keduanya 198000/200Mbps — skema penamaan beda doang, bukan tier
            // beda; ganti id di sini cuma churn tanpa guna, sama kasusnya
            // dengan "NEW 45 Mbps (150K)" vs "Net150").
            // Resolusi 4 tahap — DUA kolom (`Nama Paket`/kodeRaw dan `Paket`)
            // bisa jadi yang isinya KODE ASLI, tergantung region: Siman taruh
            // kode di `Paket` (Nama Paket cuma teks speed), Caruban taruh
            // kode di `Nama Paket` (Paket cuma teks speed "Up to 35 Mbps").
            // typo_fix yang dicek DULUAN terhadap kolom yang SALAH bisa
            // nimpa kode ASLI yang bener di kolom lain (ketahuan nyata:
            // priority "Paket duluan" buat Siman bikin typo_fix label
            // Caruban berisiko nimpa kode asli valid di `Nama Paket`).
            // Jadi: 1&2 coba APA ADANYA (byte-for-byte, TANPA typo_fix) di
            // kedua kolom dulu — kalau salah satu udah persis nama katalog,
            // itu MENANG, titik. typo_fix (3&4) baru dicoba PALING AKHIR,
            // cuma buat nutup baris yang beneran gak ketemu di kolom
            // manapun — gak pernah sempat nimpa kode valid yang udah ada.
            $paketKolRaw = array_key_exists('Harga', $row) ? trim((string) ($row['Paket'] ?? '')) : '';

            // `package_by_excel_price` (opt-in per config, 2026-12-03 Slahung):
            // acuan paket = KELUARGA kode Excel + HARGA Excel, bukan kode
            // persis. Temuan nyata: Excel nulis "NetP110" tapi harga 120000 —
            // katalog NetP110 = 110000, varian 120000-nya NetP110H. Pola lama
            // (kode persis + guard anti-churn harga+speed) bikin 280 pelanggan
            // dapat paket 110k padahal ditagih 120k, dan paket legacy
            // ("NEW 35 Mbps (138K)") gak pernah diganti ke katalog baru.
            // Di mode ini paket legacy SELALU diganti, dan kode yang gak
            // ketemu varian seharga itu DILAPORKAN, bukan diam-diam cuma
            // dibetulin harganya (itu yang bikin paket legacy tertinggal).
            if ($this->packageByExcelPrice) {
                // Kolom yang berisi KODE dipakai, bukan selalu `Nama Paket` —
                // Siman menaruh teks speed di `Nama Paket` & kode di `Paket`
                // (dulu keluarga kode hilang, NetP150 jatuh ke Net150).
                // Urutan sama dengan mode biasa: cocok LANGSUNG di kedua
                // kolom dulu, typo_fix paling akhir — typo_fix teks speed
                // Siman ("Up to 35 Mbps"→Net138) gak boleh menimpa kode asli.
                $familySource = match (true) {
                    $this->looksLikePackageCode($kodeRaw) => $kodeRaw,
                    $this->looksLikePackageCode($paketKolRaw) => $paketKolRaw,
                    $this->looksLikePackageCode($kodeRaw, $typoFixes) => $kodeRaw,
                    $this->looksLikePackageCode($paketKolRaw, $typoFixes) => $paketKolRaw,
                    default => $kodeRaw !== '' ? $kodeRaw : $paketKolRaw,
                };
                $resolved = $this->resolvePackageByFamilyAndPrice($familySource, $nominal, $typoFixes);
                if (is_string($resolved)) {
                    $skipped[] = [$namaExcel, $resolved];

                    continue;
                }

                $targetPackage = $resolved;
                $oldPrice = (float) $service->monthly_price;
                $newPrice = (float) $nominal;
                $priceChanged = abs($oldPrice - $newPrice) > 0.004;
                $packageChanged = (int) $service->internet_package_id !== $targetPackage->id;

                if (! $priceChanged && ! $packageChanged) {
                    $unchanged++;

                    continue;
                }

                $changed[] = [
                    $customer->id,
                    $customer->full_name,
                    number_format($oldPrice, 0, ',', '.'),
                    number_format($newPrice, 0, ',', '.'),
                    $targetPackage->name,
                    'Excel',
                ];

                if ($apply) {
                    DB::transaction(fn () => $this->applyCorrection($customer, $service, $targetPackage, $newPrice));
                }

                continue;
            }

            $targetPackage = null;
            if ($kodeRaw !== '') {
                $targetPackage = InternetPackage::where('package_code', $kodeRaw)->first();
            }
            if (! $targetPackage && $paketKolRaw !== '' && $paketKolRaw !== $kodeRaw) {
                $targetPackage = InternetPackage::where('package_code', $paketKolRaw)->first();
            }
            if (! $targetPackage && $kodeRaw !== '' && isset($typoFixes[$kodeRaw])) {
                $targetPackage = InternetPackage::where('package_code', $typoFixes[$kodeRaw])->first();
            }
            if (! $targetPackage && $paketKolRaw !== '' && isset($typoFixes[$paketKolRaw])) {
                $targetPackage = InternetPackage::where('package_code', $typoFixes[$paketKolRaw])->first();
            }

            // Kode paket Excel kosong + region punya `empty_code_price_map`:
            // paket ditentukan dari harga lewat peta hasil review. Harga yang
            // tidak ada di peta DILAPORKAN — jangan jatuh ke jalur "cuma
            // betulkan harga" di bawah, itu persis yang membuat paket legacy
            // salah tertinggal (temuan Caruban, lihat docblock kelas).
            if (! $targetPackage && $kodeRaw === '' && $emptyCodePriceMap !== []) {
                $mappedCode = $emptyCodePriceMap[(string) $nominal] ?? null;
                $targetPackage = $mappedCode !== null ? InternetPackage::where('package_code', $mappedCode)->first() : null;

                if (! $targetPackage) {
                    $skipped[] = [$namaExcel, $mappedCode === null
                        ? 'kode paket di Excel kosong dan harga Rp'.number_format($nominal, 0, ',', '.').' tidak ada di empty_code_price_map — perlu manual_overrides'
                        : "kode paket '{$mappedCode}' dari empty_code_price_map tidak ada di katalog — cek config"];

                    continue;
                }
            }

            if ($targetPackage) {
                $current = $service->internetPackage;
                $samePriceAndSpeed = $current
                    && abs((float) $current->monthly_price - (float) $targetPackage->monthly_price) <= 0.004
                    && (float) $current->download_speed_mbps === (float) $targetPackage->download_speed_mbps;
                $packageTierWrong = $isDefault || ! $samePriceAndSpeed;
            } elseif ($isDefault) {
                $skipped[] = [$namaExcel, "paket pelanggan masih kosong, dan kode paket '{$kodeRaw}' di Excel tidak dikenal katalog — perlu di-assign manual dulu"];

                continue;
            } else {
                // Kode Excel tidak dikenal katalog — gak bisa pastikan tier
                // yang benar, fallback ke "cuma betulkan harga" (bandingkan
                // harga paket SAAT INI vs nominal Excel, seperti sebelumnya).
                $currentPackagePrice = $service->internetPackage ? (float) $service->internetPackage->monthly_price : null;
                $packageTierWrong = $currentPackagePrice === null || abs($currentPackagePrice - $nominal) > 0.004;
            }

            if (! $packageTierWrong) {
                $targetPackage = null;
            }

            $oldPrice = (float) $service->monthly_price;
            $newPrice = (float) $nominal;
            $priceChanged = abs($oldPrice - $newPrice) > 0.004;
            $packageChanged = $targetPackage && (int) $service->internet_package_id !== $targetPackage->id;

            if (! $priceChanged && ! $packageChanged) {
                $unchanged++;

                continue;
            }

            $changed[] = [
                $customer->id,
                $customer->full_name,
                number_format($oldPrice, 0, ',', '.'),
                number_format($newPrice, 0, ',', '.'),
                $targetPackage ? $targetPackage->name : ($service->internetPackage?->name ?? '-'),
                'Excel',
            ];

            if ($apply) {
                DB::transaction(fn () => $this->applyCorrection($customer, $service, $targetPackage, $newPrice));
            }
        }

        // manual_overrides — nama yang gak bisa dicocokkan otomatis dari
        // Excel (ambigu/typo parah/gak ada barisnya) tetap lewat SATU command
        // ini, jalur koreksi yang SAMA (applyCorrection(), non-prorate) —
        // lihat docblock kelas ini kenapa "Ganti Paket" UI gak boleh dipakai
        // buat kasus migrasi.
        foreach ($manualOverrides as $cid => $packageCode) {
            $customer = $this->findCustomerByCidWithSuffixFallback($pop, $cid);

            if (! $customer) {
                $skipped[] = ["[manual_override] {$cid}", 'CID ini tidak ditemukan di Region yang dipilih — cek lagi CID-nya atau Region yang dipilih'];

                continue;
            }

            // CID disebut eksplisit di manual_overrides = admin tahu
            // pelanggan ini ADA, walau koreksinya di bawah nanti gagal
            // (service/kode paket invalid) — tetap jangan ikut diputus.
            $presentCustomerIds[$customer->id] = true;

            $service = $customer->customerService;
            if (! $service) {
                $skipped[] = [$customer->full_name." ({$cid})", 'pelanggan ketemu, tapi belum punya data layanan (customer_service) — gak bisa dikoreksi'];

                continue;
            }

            $targetPackage = InternetPackage::where('package_code', $packageCode)->first();
            if (! $targetPackage) {
                $skipped[] = [$customer->full_name." ({$cid})", "kode paket manual_override '{$packageCode}' tidak ada di katalog — cek lagi penulisannya"];

                continue;
            }

            $oldPrice = (float) $service->monthly_price;
            $newPrice = (float) $targetPackage->monthly_price;
            $priceChanged = abs($oldPrice - $newPrice) > 0.004;
            $packageChanged = (int) $service->internet_package_id !== $targetPackage->id;

            if (! $priceChanged && ! $packageChanged) {
                $unchanged++;

                continue;
            }

            $changed[] = [
                $customer->id,
                $customer->full_name,
                number_format($oldPrice, 0, ',', '.'),
                number_format($newPrice, 0, ',', '.'),
                $targetPackage->name,
                'Manual Override',
            ];

            if ($apply) {
                DB::transaction(fn () => $this->applyCorrection($customer, $service, $targetPackage, $newPrice));
            }
        }

        // Identitas per legacy (`--legacy-sql`) — SEMUA pelanggan Pop ini,
        // bukan cuma yang ada di Excel: desa salah hasil migrasi tidak ada
        // hubungannya dengan rekap kolektor.
        $villageChanges = [];
        if ($legacyIdentities !== null) {
            $villageChanges = $this->reconcileLegacyIdentities($pop, $legacyIdentities, $apply, $skipped);
        }

        $terminated = [];
        if ($terminateMissing) {
            // Eager-load customerService (dipakai CustomerTerminationService::
            // terminate()), portalAccount (dipakai CustomerObserver::updated()
            // begitu status jadi TERMINATED, buat disable akun portal), dan
            // customerService.customer (CustomerService::boot() 'saved' hook
            // manggil $service->customer->recalculateCompleteness() begitu
            // service_status diupdate ke 'berhenti'). `Model::
            // preventLazyLoading()` aktif di luar production (lihat
            // AppServiceProvider), jadi tanpa ini meledak "Attempted to lazy
            // load" begitu dipanggil dari console command (gak ada request
            // HTTP yang biasa nge-trigger eager load di controller).
            // Pelanggan Bisnis TIDAK pernah ada di rekap kolektor (ditagih
            // terpisah) — temuan 2026-11-23: Siman "Taman Jatimori",
            // Caruban "SMAN Pilangkenceng". "Tidak ada di Excel" bukan bukti
            // mereka berhenti, jadi `--terminate-missing` gak boleh menilai
            // mereka sama sekali. Bisnis = `customer_type` BISNIS (data
            // legacy) ATAU paket berkategori Bisnis (definisi sistem, sama
            // dengan antrean Verifikasi BD) — dua sumber karena data migrasi
            // belum tentu paketnya masuk kategori Bisnis.
            $businessCategories = PackageCategory::query()
                ->whereNotNull('installation_fee_approval_role_id')
                ->pluck('name')
                ->all();

            $candidates = Customer::query()
                ->with(['customerService.customer', 'customerService.internetPackage', 'portalAccount'])
                ->where('pop_id', $pop->id)
                ->whereNotIn('id', array_keys($presentCustomerIds))
                ->whereIn('status', [WorkflowTransition::ACTIVE->value, WorkflowTransition::SUSPENDED->value])
                ->get();

            foreach ($candidates as $customer) {
                $isBusiness = mb_strtoupper(trim((string) $customer->customer_type)) === 'BISNIS'
                    || in_array($customer->customerService?->internetPackage?->category, $businessCategories, true);
                if ($isBusiness) {
                    $skipped[] = [$customer->full_name." ({$customer->cid})", 'pelanggan Bisnis — ditagih di luar rekap kolektor, tidak dinilai --terminate-missing (putus lewat manual_terminate_cids / form Putus Langganan)'];

                    continue;
                }

                if ($customer->cid !== null && $this->cidMatchesAnyBySuffix($customer->cid, $keepCids)) {
                    $skipped[] = [$customer->full_name." ({$customer->cid})", 'tidak ada di Excel, tapi dilindungi keep_cids di config — tidak diputus'];

                    continue;
                }

                $activationDate = $customer->customerService?->activation_date?->format('Y-m-d');
                if ($activationDate !== null && $activationDate > $rekapDate) {
                    $skipped[] = [$customer->full_name." ({$customer->cid})", "aktif {$activationDate}, setelah tanggal rekap {$rekapDate} — wajar belum ada di Excel, tidak diputus"];

                    continue;
                }

                $note = 'Reconcile Excel '.basename($fullPath)." ({$pop->name}, ".now()->toDateString().'): tidak ditemukan di rekap';

                $this->terminateCandidate($customer, $note, $actor, $apply, $skipped, $terminated);
            }
        }

        // `manual_terminate_cids` (2026-11-21, kasus Siman) — pelanggan yang
        // SECARA EKSPLISIT diketahui admin sudah putus langganan di lapangan,
        // walau baris Excel-nya masih ada (kolektor belum coret dari rekap —
        // Excel rekap kolektor TIDAK selalu baru, beda dari `--terminate-missing`
        // yang justru mempercayai Excel sebagai sumber kebenaran). Daftar CID
        // ini HARUS hasil review manual admin, BUKAN ditebak dari pola apa
        // pun — sama prinsipnya dengan `manual_overrides`, cuma buat status
        // putus bukan koreksi paket. Jalan independen dari `--terminate-missing`
        // (gak butuh flag itu aktif) karena ini daftar eksplisit, bukan hasil
        // deteksi otomatis "gak ada di Excel".
        if ($manualTerminateCids !== []) {
            foreach ($manualTerminateCids as $cid => $ownDate) {
                $customer = $this->findCustomerByCidWithSuffixFallback($pop, $cid);
                $customer?->load(['customerService.customer', 'portalAccount']);

                if (! $customer) {
                    // CID tidak ada di DB Region ini = sudah dicoret dari sistem
                    // (putus lama, CID dikosongkan). Keputusan admin "harus putus"
                    // sudah terpenuhi, jadi BUKAN "dilewati butuh review" — kalau
                    // masuk tabel Dilewati, laporan minta review yang sama tiap run.
                    $this->line("[manual_terminate] {$cid}: tidak ada di Region ini — dianggap sudah putus, tidak diproses.");

                    continue;
                }

                if (! in_array($customer->status, [WorkflowTransition::ACTIVE->value, WorkflowTransition::SUSPENDED->value], true)) {
                    // Sudah terminated (atau status lain) — bukan error, cuma
                    // gak ada yang perlu dikerjakan lagi.
                    continue;
                }

                $note = 'Reconcile Excel '.basename($fullPath)." ({$pop->name}, ".now()->toDateString().'): ditandai putus manual oleh admin';

                $this->terminateCandidate(
                    $customer, $note, $actor, $apply, $skipped, $terminated,
                    $ownDate !== null ? Carbon::parse($ownDate)->startOfDay() : null,
                );
            }
        }

        // Sheet DEAKTIVASI (2026-11-23, kasus Siman) — kolektor mencatat
        // pelanggan yang berhenti di sheet terpisah, tapi barisnya di sheet
        // tagihan sering BELUM dicoret ("Sulastri Doplang" ada di dua-duanya).
        // Dulu cuma sheet pertama yang dibaca, jadi pelanggan itu tetap
        // aktif. Diperlakukan sama dengan `manual_terminate_cids`: keputusan
        // eksplisit kolektor, menang atas baris tagihan. Pencocokan CID
        // wajib lolos sanity check nama — CID Excel bisa nyasar (lihat
        // `findCustomerFromRow()`); yang gak ketemu dilaporkan, bukan ditebak.
        foreach ($deactivationRows as [$cid, $nama]) {
            $customer = $this->findCustomerFromRow($pop, $cid, $nameAliases[$nama] ?? $nama);

            if (! $customer) {
                $skipped[] = ["[DEAKTIVASI] {$cid} {$nama}", 'tidak ketemu pelanggan di Region ini (CID/nama tidak cocok) — cek manual'];

                continue;
            }

            if (! in_array($customer->status, [WorkflowTransition::ACTIVE->value, WorkflowTransition::SUSPENDED->value], true)) {
                continue;
            }

            $customer->load(['customerService.customer', 'portalAccount']);
            $note = 'Reconcile Excel '.basename($fullPath)." ({$pop->name}, ".now()->toDateString().'): tercatat di sheet DEAKTIVASI';

            $this->terminateCandidate($customer, $note, $actor, $apply, $skipped, $terminated);
        }

        if ($changed !== []) {
            $this->table(['Customer ID', 'Nama', 'Harga Lama', 'Harga Baru', 'Paket', 'Sumber'], $changed);
        }

        if ($villageChanges !== []) {
            $this->newLine();
            $this->warn('Koreksi Desa (sesuai legacy):');
            $this->table(['Customer ID', 'Nama', 'Desa Lama', 'Desa Baru (legacy)'], $villageChanges);
        }

        if ($terminated !== []) {
            $this->newLine();
            $this->warn('Akan Diputus Langganan:');
            $this->table(['Customer ID', 'Nama', 'Tanggal Putus'], $terminated);
        }

        if ($reactivated !== []) {
            $this->newLine();
            $this->warn('Akan Diaktifkan Kembali:');
            $this->table(['Customer ID', 'Nama', 'CID', 'Status Lama', 'Jalur'], $reactivated);
        }

        if ($skipped !== []) {
            $this->newLine();
            $this->warn('Dilewati (butuh review manual):');
            // Temuan nyata 2026-12-03 (Slahung): pelanggan yang baris Excel-nya
            // sendiri rusak/tidak match TAPI punya `manual_overrides` tetap
            // nongol di tabel ini (laporan loop baca-Excel, independen dari
            // loop manual_overrides di bawahnya) — padahal koreksinya SUDAH
            // berhasil ditulis lewat `manual_overrides` dan nongol juga di
            // tabel "Koreksi Paket" di atas. User yang lihat dua laporan soal
            // orang yang sama (satu "dilewati", satu "diubah") WAJAR kebingungan
            // kalau tidak dijelaskan — bukan berarti ada yang terlewat.
            if ($manualOverrides !== []) {
                $this->comment("Catatan: sebagian baris di atas bisa jadi SUDAH dikoreksi lewat manual_overrides (laporan dobel by design — baris Excel aslinya rusak/tidak match, tapi CID-nya ketemu juga di manual_overrides). Cek tabel 'Koreksi Paket' SEBELUM tabel ini buat status final tiap CID — tabel ini TIDAK berarti pelanggannya belum dikoreksi.");
            }
            $this->table(['Nama Excel', 'Alasan'], $skipped);
        }

        $this->newLine();
        $this->info(sprintf(
            '%s: %d diubah, %d sudah cocok (tidak disentuh), %d dilewati, %d diputus langganan, %d diaktifkan kembali%s.',
            $apply ? 'Selesai' : 'Dry-run selesai',
            count($changed),
            $unchanged,
            count($skipped),
            count($terminated),
            count($reactivated),
            $legacyIdentities !== null ? ', '.count($villageChanges).' desa dikoreksi' : '',
        ));

        return self::SUCCESS;
    }

    /**
     * Satu-satunya titik tulis koreksi paket/harga + sinkron `customers`
     * + koreksi invoice stale — dipakai baris Excel MAUPUN `manual_overrides`,
     * supaya dua jalur itu gak pernah menyimpang (lihat docblock kelas).
     */
    private function applyCorrection(Customer $customer, CustomerService $service, ?InternetPackage $targetPackage, float $newPrice): void
    {
        $discount = (float) ($service->discount ?? 0);
        $ppnPercent = (float) ($service->ppn ?? 0);
        $discounted = max(0.0, $newPrice - $discount);
        $totalMonthlyBill = round($discounted * (1 + $ppnPercent / 100), 2);

        $attributes = [
            'monthly_price' => $newPrice,
            'total_monthly_bill' => $totalMonthlyBill,
        ];

        if ($targetPackage) {
            $attributes['internet_package_id'] = $targetPackage->id;
            $attributes['package_name_snapshot'] = $targetPackage->name;
            $attributes['download_speed_snapshot'] = $targetPackage->download_speed_mbps !== null ? $targetPackage->download_speed_mbps.' Mbps' : null;
            $attributes['upload_speed_snapshot'] = $targetPackage->upload_speed_mbps !== null ? $targetPackage->upload_speed_mbps.' Mbps' : null;
        }

        $service->updateQuietly($attributes);

        // `customers.internet_package_id` adalah KOLOM SENDIRI, duplikat
        // dari `customer_services.internet_package_id` — List Pelanggan &
        // Detail Pelanggan baca dari kolom Customer ini, BUKAN dari
        // customer_service (lihat `CustomerPackageService::change()` baris
        // `$customer->update(['internet_package_id' => ...])`, satu-satunya
        // invariant yang menjaga 2 kolom ini sinkron). Lupa update ini =
        // paket di List/Detail tetap kelihatan data lama walau
        // customer_service-nya sudah benar (bug nyata, ketauan user
        // 2026-11-02).
        if ($targetPackage) {
            $customer->updateQuietly(['internet_package_id' => $targetPackage->id]);
        }

        // Invoice BULANAN yang belum dibayar sama sekali (`paid_amount = 0`)
        // bisa udah terbit DULUAN (lewat `billing:generate-monthly-invoices`,
        // jalan sendiri lewat scheduler, bisa bersamaan dengan command ini)
        // pakai `monthly_price` yang BELUM dibetulkan — nominalnya nyangkut
        // stale walau customer_service di atas sudah benar (temuan nyata
        // user 2026-11-02). Disamakan di sini, SATU jalur, TANPA prorate —
        // beda dari `CustomerPackageService::change()` yang sengaja memblend
        // hari lama+baru buat event ganti paket SUNGGUHAN. HANYA invoice
        // belum_dibayar+paid_amount=0 — invoice yang sudah kena bayar
        // sebagian/lunas TIDAK PERNAH disentuh di sini.
        $service->refresh();
        Invoice::where('customer_service_id', $service->id)
            ->where('invoice_type', InvoiceType::BULANAN->value)
            ->where('invoice_status', 'belum_dibayar')
            ->where('paid_amount', 0)
            ->each(function (Invoice $invoice) use ($service) {
                $discount = (float) ($service->discount ?? 0);
                $ppnPercent = (float) ($service->ppn ?? 0);
                $afterDiscount = max(0, (float) $service->monthly_price - $discount);
                $ppnAmount = round($afterDiscount * ($ppnPercent / 100), 2);
                $totalAmount = $afterDiscount + $ppnAmount;

                if (abs((float) $invoice->total_amount - $totalAmount) <= 0.004) {
                    return;
                }

                $invoice->update([
                    'internet_package_id' => $service->internet_package_id,
                    'subtotal' => (float) $service->monthly_price,
                    'discount' => $discount,
                    'ppn' => $ppnPercent,
                    'total_amount' => $totalAmount,
                    'remaining_amount' => $totalAmount,
                ]);

                app(InvoiceItemBuilder::class)->rebuildFor($invoice, [[
                    'category_code' => RevenueCategory::CODE_JASA_LAYANAN_INTERNET,
                    'subcategory_code' => RevenueSubcategory::CODE_LANGGANAN_BULANAN,
                    'description' => "Langganan {$invoice->billing_period}",
                    'amount' => (float) $service->monthly_price,
                ]]);
            });
    }

    /**
     * Pengecekan longgar SENGAJA (bukan exact match) — nama kolektor di
     * Excel sering ada embel-embel ("adelia dwi rahmawati taufik" vs DB
     * "Adelia Dwi Rahmawati"), substring 1 arah cukup. Ini BUKAN pengganti
     * matching nama yang ketat di fallback (tidak dipakai buat nyari
     * pelanggan) — cuma SANITY CHECK terakhir sebelum percaya hasil lookup
     * CID, biar CID yang nyasar ke pelanggan gak nyambung ketahuan duluan.
     */
    private function namaCocokLonggar(string $namaExcel, string $namaDb): bool
    {
        // Normalisasi pemisah (spasi dobel, strip "-"/"_") SEBELUM substring
        // check — temuan nyata: "warung-hari-martono" (Excel) vs "Warung Hari
        // Martono" (DB) itu ORANG/USAHA YANG SAMA, cuma beda gaya penulisan
        // kolektor, bukan nama yang gak nyambung. Spasi di DALAM kata TIDAK
        // dihapus (cuma dirapatkan) — "Kasti Ningsih" vs "Kastiningsih"
        // SENGAJA tetap gak dianggap cocok, karena gabung/pisah kata beresiko
        // nabrak orang lain yang beneran berbeda.
        $normalize = fn (string $s): string => trim(preg_replace('/[^a-z0-9]+/', ' ', mb_strtolower($s)));

        $a = $normalize($namaExcel);
        $b = $normalize($namaDb);

        if ($a === '' || $b === '') {
            return false;
        }

        return str_contains($a, $b) || str_contains($b, $a);
    }

    /**
     * Satu-satunya titik yang memanggil `CustomerTerminationService::terminate()`
     * dari command ini — dipakai `--terminate-missing` DAN `manual_terminate_cids`,
     * supaya dua jalur itu selalu mencatat reason/note dengan cara yang sama.
     * `firstOrCreate` reason baru dijalankan saat `$apply` true — dry-run TIDAK
     * boleh meninggalkan baris master alasan baru di DB.
     *
     * `$ownDate` = tanggal putus khusus pelanggan ini (peta
     * `manual_terminate_cids`), menang atas tanggal default command.
     */
    private function terminateCandidate(Customer $customer, string $note, ?User $actor, bool $apply, array &$skipped, array &$terminated, ?Carbon $ownDate = null): void
    {
        $terminatedAt = $ownDate ?? $this->terminatedAt;

        // Aktif SETELAH tanggal putus = tanggal mustahil. Dilaporkan, bukan
        // diputus dengan terminated_at sebelum activation_date (dibaca
        // laporan sebagai "putus sebelum pasang"). --terminate-missing sudah
        // menyaring ini lewat --rekap-date; jalur manual/DEAKTIVASI belum.
        $activationDate = $customer->customerService?->activation_date;
        if ($activationDate !== null && $terminatedAt !== null && Carbon::parse($activationDate)->gt($terminatedAt)) {
            $skipped[] = [
                $customer->full_name." ({$customer->cid})",
                'aktif '.Carbon::parse($activationDate)->toDateString().', setelah tanggal putus '.$terminatedAt->toDateString().' — cek tanggal putusnya, tidak diputus',
            ];

            return;
        }

        if ($apply) {
            $reason = CustomerTerminationReason::firstOrCreate(
                ['name' => self::TERMINATION_REASON_NAME],
                ['default_penalty_amount' => 0, 'is_active' => true],
            );

            try {
                app(CustomerTerminationService::class)->terminate($customer, [
                    'termination_reason_id' => $reason->id,
                    'termination_note' => $note,
                    'penalty_amount' => 0,
                ], $actor->id, $terminatedAt);
            } catch (Throwable $e) {
                $skipped[] = [$customer->full_name." ({$customer->id})", 'gagal diputus otomatis: '.$e->getMessage()];

                return;
            }
        }

        $terminated[] = [$customer->id, $customer->full_name, $terminatedAt?->toDateString() ?? '-'];
    }

    /**
     * @param  array<int|string, string>  $raw  daftar CID atau peta CID => tanggal
     * @return array<string, string|null>
     */
    private function normalizeManualTerminateCids(array $raw): array
    {
        if (array_is_list($raw)) {
            return array_fill_keys(array_map('strval', $raw), null);
        }

        return array_map(fn ($date) => $date === null || $date === '' ? null : (string) $date, $raw);
    }

    /**
     * Alasan tanggal putus ditolak, atau null kalau sah. Satu aturan untuk
     * --terminated-at dan tanggal per CID: format persis Y-m-d (bukan
     * 21/05/2026 — ambigu hari/bulan) dan tidak di masa depan.
     */
    private function invalidDateReason(string $date): ?string
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (! $parsed || $parsed->format('Y-m-d') !== $date) {
            return 'harus berformat YYYY-MM-DD';
        }

        if ($date > now()->toDateString()) {
            return 'ada di masa depan — tanggal putus tidak boleh melewati hari ini';
        }

        return null;
    }

    /**
     * Cari pelanggan dari satu baris Excel di luar jalur koreksi utama (baris
     * rusak, sheet DEAKTIVASI): CID persis → suffix "RQ…" unik → nama persis
     * unik. Hasil lewat CID wajib lolos `namaCocokLonggar()` — aturan sama
     * dengan loop utama, supaya CID nyasar gak pernah memutus/melindungi
     * pelanggan yang salah. Ambigu = null, tidak ditebak.
     */
    private function findCustomerFromRow(Pop $pop, string $cid, string $nama): ?Customer
    {
        $customer = null;

        if ($cid !== '') {
            $customer = Customer::query()->where('pop_id', $pop->id)->where('cid', $cid)->first();

            if (! $customer && preg_match('/RQ\d+$/', $cid, $suffix)) {
                $bySuffix = Customer::query()->where('pop_id', $pop->id)->where('cid', 'like', '%'.$suffix[0])->get();
                $customer = $bySuffix->count() === 1 ? $bySuffix->first() : null;
            }

            if ($customer && ! $this->namaCocokLonggar($nama, $customer->full_name)) {
                $customer = null;
            }
        }

        if (! $customer && $nama !== '') {
            $byName = Customer::query()
                ->where('pop_id', $pop->id)
                ->whereRaw('LOWER(TRIM(full_name)) = ?', [mb_strtolower(trim($nama))])
                ->get();
            $customer = $byName->count() === 1 ? $byName->first() : null;
        }

        return $customer;
    }

    /**
     * Cari pelanggan di Pop ini dari CID yang DIKETAHUI admin benar
     * (`manual_overrides`, `manual_terminate_cids`) — CID persis dulu, lalu
     * fallback suffix "RQ…" KALAU jatuh ke TEPAT 1 pelanggan. Beda dari
     * `findCustomerFromRow()`: dua config ini tidak punya nama Excel buat
     * sanity check tambahan — kepercayaannya murni CID + keunikan suffix,
     * karena entrinya memang hasil review manual admin, bukan baris Excel
     * yang bisa nyasar.
     *
     * Temuan nyata Siman 2026-12-04: config ditulis pakai CID lama/salah
     * prefix (`D00RQ000030`) padahal CID sistem SEKARANG `D1X6ARQ000030`
     * (migrasi/rename region meregenerasi prefix CID, nomor urut "RQ…" di
     * buntutnya tetap sama). Exact match `where('cid', $cid)` gagal diam-
     * diam — override TIDAK terpasang dan pelanggannya malah dianggap
     * "tidak ada" (bisa ikut salah diputus `--terminate-missing` kalau CID
     * yang sama juga dipakai di `keep_cids`). Sebelum fix ini, 436 dari 862
     * `manual_overrides` Siman gagal kepasang karena prefix mismatch ini.
     */
    private function findCustomerByCidWithSuffixFallback(Pop $pop, string $cid): ?Customer
    {
        $customer = Customer::query()->where('pop_id', $pop->id)->where('cid', $cid)->first();

        if (! $customer && preg_match('/RQ\d+$/', $cid, $suffix)) {
            $bySuffix = Customer::query()->where('pop_id', $pop->id)->where('cid', 'like', '%'.$suffix[0])->get();
            $customer = $bySuffix->count() === 1 ? $bySuffix->first() : null;
        }

        return $customer;
    }

    /**
     * Aktivasi kembali CID hasil review admin (`reactivate_cids`) — kebalikan
     * `manual_terminate_cids`. Keputusan admin, bukan hasil deteksi otomatis.
     *
     * @param  array<int, array{0: string, 1: string}>  $skipped
     * @param  array<int, array<int, string>>  $reactivated
     */
    private function reactivateConfiguredCustomers(Pop $pop, ?User $actor, bool $apply, array &$skipped, array &$reactivated): void
    {
        foreach ($this->reactivateCids as $cid) {
            $customer = $this->findCustomerForReactivation($pop, $cid);

            if (! $customer) {
                $skipped[] = ["[reactivate] {$cid}", 'CID/kode ini tidak ditemukan di Region yang dipilih — cek lagi CID-nya atau Region yang dipilih'];

                continue;
            }

            if (in_array($customer->status, [WorkflowTransition::ACTIVE->value, WorkflowTransition::SUSPENDED->value], true)) {
                if ((string) $customer->cid === $cid) {
                    continue;
                }

                $skipped[] = ["[reactivate] {$cid}", "sudah aktif, tapi CID sistem '{$customer->cid}' beda dari CID config — tidak ditimpa, cek manual"];

                continue;
            }

            $oldStatus = (string) $customer->status;
            $oldCid = $customer->cid;
            $currentStatus = WorkflowTransition::tryFrom($oldStatus);
            // State machine punya jalur langsung TERMINATED/SUSPENDED → ACTIVE
            // (jalur resmi "Langganan Lagi"). Status lain (waiting_installation,
            // rejected, dst.) tidak punya — dikoreksi langsung lewat
            // activateMigratedStuck(), lihat docblock method itu.
            $viaWorkflow = $currentStatus !== null && $currentStatus->canTransitionTo(WorkflowTransition::ACTIVE);

            $reactivated[] = [
                (string) $customer->id,
                $customer->full_name,
                $cid,
                $oldStatus,
                $viaWorkflow ? 'State machine (Langganan Lagi)' : 'Koreksi data migrasi',
            ];

            if (! $apply) {
                continue;
            }

            $note = "Rekonsiliasi Excel: dikonfirmasi masih aktif (status lama {$oldStatus})";

            DB::transaction(function () use ($customer, $cid, $oldCid, $oldStatus, $viaWorkflow, $note, $actor) {
                // CID ditulis eksplisit SEBELUM transisi. CustomerObserver hanya
                // menghitung ulang CID kalau kosong atau jaringan berubah, jadi
                // nilai hasil review admin yang dipakai — bukan generateComplexCid
                // yang segmennya bisa beda (mis. E00RQ… vs E1X7ARQ…).
                if ((string) $customer->cid !== $cid) {
                    $customer->cid = $cid;
                    $customer->save();
                }

                if ($viaWorkflow) {
                    app(CustomerWorkflowService::class)->transition($customer, WorkflowTransition::ACTIVE, $note);
                } else {
                    $this->activateMigratedStuck($customer, $cid, $oldCid, $oldStatus, $note, $actor);
                }

                $customer->customerService?->update([
                    'service_status' => 'active',
                    'billing_status' => 'active',
                ]);

                // Samakan dengan tombol "Langganan Lagi": flag "alat sudah
                // diambil" dari masa langganan lama dicabut supaya badge tidak
                // menyesatkan dan tombol Ambil Alat tidak menolak pemutusan
                // berikutnya. Riwayatnya tetap ada di `device_retrieval_logs`.
                $customer->customerDevice?->update([
                    'device_retrieved_at' => null,
                    'retrieval_waived_at' => null,
                    'retrieval_waived_by' => null,
                ]);
            });
        }
    }

    /**
     * Cari pelanggan untuk `reactivate_cids`. Beda dari
     * `findCustomerByCidWithSuffixFallback()` karena pelanggan hasil migrasi
     * yang berstatus putus/gagal TIDAK punya CID sama sekali (CID hanya
     * digenerate untuk status active/suspended) — satu-satunya jejak yang
     * tersisa adalah REQ ID (`customer_code`, mis. RQ000480). Tanpa fallback
     * ketiga ini, CID dari config tidak akan pernah ketemu walau namanya ada.
     */
    private function findCustomerForReactivation(Pop $pop, string $cid): ?Customer
    {
        $customer = Customer::query()->where('pop_id', $pop->id)->where('cid', $cid)->first();

        if (! preg_match('/RQ\d+$/', $cid, $suffix)) {
            return $customer;
        }

        if (! $customer) {
            $bySuffix = Customer::query()->where('pop_id', $pop->id)->where('cid', 'like', '%'.$suffix[0])->get();
            $customer = $bySuffix->count() === 1 ? $bySuffix->first() : null;
        }

        if (! $customer) {
            $byCode = Customer::query()->where('pop_id', $pop->id)->where('customer_code', $suffix[0])->get();
            $customer = $byCode->count() === 1 ? $byCode->first() : null;
        }

        return $customer;
    }

    /**
     * Koreksi data migrasi: pelanggan tertahan di tahap non-aktif (mis.
     * `waiting_installation` sejak 2026-04) padahal kenyataannya sudah
     * berlangganan — legacy cuma tidak pernah menyelesaikan alurnya, dan
     * rekap kolektor terbaru tetap menagihnya. State machine sengaja TIDAK
     * dipaksa lewat rantai transisi palsu (waiting_installation →
     * installation_in_progress → verification_admin → active) karena tiap
     * hop membuat task/antrean baru yang tidak pernah benar-benar terjadi.
     * Ditulis langsung + audit + status log — pola yang SAMA dengan koreksi
     * manual pelanggan migrasi tertahan (audit `activate_migrated_stuck`,
     * customer 1799, 2026-12-11).
     */
    private function activateMigratedStuck(Customer $customer, string $cid, ?string $oldCid, string $oldStatus, string $note, ?User $actor): void
    {
        $customer->status = WorkflowTransition::ACTIVE->value;
        $customer->save();

        AuditLog::create([
            'user_id' => $actor?->id ?? 1,
            'module' => 'Data Pelanggan',
            'action' => 'reactivate_migrated_stuck',
            'auditable_type' => Customer::class,
            'auditable_id' => $customer->id,
            'old_values' => ['cid' => $oldCid, 'status' => $oldStatus],
            'new_values' => ['cid' => $cid, 'status' => WorkflowTransition::ACTIVE->value, 'note' => $note],
            'created_at' => now(),
        ]);

        CustomerStatusLog::create([
            'customer_id' => $customer->id,
            'from_status' => $oldStatus,
            'to_status' => WorkflowTransition::ACTIVE->value,
            'changed_by' => $actor?->id,
            'note' => $note,
        ]);
    }

    /**
     * `$needle` (CID sistem pelanggan yang SUDAH ketemu) dibandingkan ke
     * daftar CID config (`keep_cids`) lewat suffix "RQ…", bukan string
     * persis — alasan sama dengan `findCustomerByCidWithSuffixFallback()`.
     * Tanpa ini, `keep_cids` yang ditulis pakai CID prefix lama diam-diam
     * tidak melindungi siapa pun, dan pelanggannya ikut diputus
     * `--terminate-missing` padahal admin sudah bilang jangan.
     *
     * @param  string[]  $haystack
     */
    private function cidMatchesAnyBySuffix(string $needle, array $haystack): bool
    {
        if (in_array($needle, $haystack, true)) {
            return true;
        }

        if (! preg_match('/RQ\d+$/', $needle, $suffix)) {
            return false;
        }

        foreach ($haystack as $candidate) {
            if (str_ends_with($candidate, $suffix[0])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Baca sheet "DEAKTIVASI" (nama dicocokkan tanpa peduli huruf besar &
     * spasi — aslinya "DEAKTIVASI " ber-spasi). Sheet ini tanpa header yang
     * konsisten (kadang ada kolom "connexa" di antara No dan CID), jadi CID
     * dicari per sel (pola "...RQ123456"), nama = sel teks sesudahnya.
     * File CSV atau tanpa sheet itu = daftar kosong.
     *
     * @return list<array{0: string, 1: string}>
     */
    private function readDeactivationSheet(string $fullPath): array
    {
        if (! str_ends_with(mb_strtolower($fullPath), '.xlsx')) {
            return [];
        }

        $sheetName = collect(SimpleExcelReader::create($fullPath)->getSheetNames())
            ->first(fn (string $name) => mb_strtoupper(trim($name)) === 'DEAKTIVASI');
        if ($sheetName === null) {
            return [];
        }

        $rows = [];
        foreach (SimpleExcelReader::create($fullPath)->fromSheetName($sheetName)->noHeaderRow()->getRows() as $row) {
            $cells = array_values(array_map(fn ($v) => is_scalar($v) ? trim((string) $v) : '', $row));
            foreach ($cells as $i => $cell) {
                if (preg_match('/^[A-Z0-9]*RQ\d+$/i', $cell)) {
                    $rows[] = [strtoupper($cell), $cells[$i + 1] ?? ''];

                    break;
                }
            }
        }

        return $rows;
    }

    /**
     * Paket katalog dari keluarga kode Excel + harga Excel (mode
     * `package_by_excel_price`). Keluarga = kode tanpa spasi ("Net P110" →
     * "NetP110") plus varian satu huruf di belakangnya (NetP110B…H).
     * Kalau >1 varian seharga itu, kode persis yang menang (Net150 vs
     * Net150B, keduanya 150000); selain itu ambigu → dilaporkan.
     *
     * @param  array<string, string>  $typoFixes
     * @return InternetPackage|string paket target, atau alasan skip
     */
    private function resolvePackageByFamilyAndPrice(string $kodeRaw, int $nominal, array $typoFixes): InternetPackage|string
    {
        $stripped = preg_replace('/\s+/', '', $kodeRaw);
        $family = $typoFixes[$kodeRaw] ?? $typoFixes[$stripped] ?? $stripped;
        $hargaLabel = 'Rp'.number_format($nominal, 0, ',', '.');

        if ($family === '') {
            return "kode paket di Excel kosong — tidak bisa tentukan paket {$hargaLabel}, perlu manual_overrides";
        }

        $pattern = '/^'.preg_quote($family, '/').'[A-Z]?$/i';
        $candidates = InternetPackage::query()
            ->where('package_code', 'like', $family.'%')
            ->get()
            ->filter(fn (InternetPackage $p) => preg_match($pattern, $p->package_code) === 1
                && abs((float) $p->monthly_price - $nominal) <= 0.004)
            ->values();

        if ($candidates->count() > 1) {
            $exact = $candidates->first(fn (InternetPackage $p) => strcasecmp($p->package_code, $family) === 0);
            if ($exact) {
                return $exact;
            }

            return "kode '{$kodeRaw}' {$hargaLabel} cocok ke >1 varian katalog (".$candidates->pluck('package_code')->implode(', ').') — perlu manual_overrides';
        }

        if ($candidates->isEmpty() && $this->packageByPriceFallback) {
            $byPrice = $this->resolveHomePackageByPrice($nominal);
            if ($byPrice !== null) {
                return $byPrice;
            }
        }

        if ($candidates->isEmpty()) {
            return "tidak ada varian paket '{$family}' seharga {$hargaLabel} di katalog — perlu manual_overrides atau tambah paket di katalog";
        }

        return $candidates->first();
    }

    /**
     * Identitas pelanggan dari dump legacy, per CID sistem
     * (KODEAPP + kategori + kode distribusi + IDPERMINTAAN — rumus yang sama
     * dengan CID hasil migrasi) dan per IDPERMINTAAN (cadangan kalau CID
     * sistem sudah di-regenerate). Desa dari `IDWILAYAH` → `tb_alamat`;
     * kolom DESA `pengguna` cuma cadangan — di caru_db kolom itu kosong
     * untuk 217 pelanggan, justru itu akar desa salah hasil migrasi.
     *
     * @return array{by_cid: array<string, array<string, ?string>>, by_rq: array<string, array<string, ?string>>}|null
     */
    private function loadLegacyIdentities(string $path): ?array
    {
        $fullPath = str_starts_with($path, '/') ? $path : base_path($path);
        if (! file_exists($fullPath)) {
            $this->error("Dump legacy tidak ditemukan: {$fullPath}");

            return null;
        }

        $sql = (string) file_get_contents($fullPath);

        $alamat = [];
        foreach ($this->parseTableData($sql, 'tb_alamat') as $row) {
            $alamat[$row['IDWILAYAH']] = $row;
        }

        $pengguna = [];
        foreach ($this->parseTableData($sql, 'pengguna') as $row) {
            $pengguna[$row['IDPENGGUNA']] = $row;
        }

        $byCid = [];
        $byRq = [];
        foreach ($this->parseTableData($sql, 'prosedure_permintaan_wifi') as $row) {
            $person = $pengguna[$row['IDPENGGUNA'] ?? ''] ?? null;
            if ($person === null) {
                continue;
            }

            $wilayah = $alamat[$person['IDWILAYAH'] ?? ''] ?? null;
            $identity = [
                'nama' => trim(str_replace('-', ' ', trim(($person['NAMADEPAN'] ?? '').' '.($person['NAMABELAKANG'] ?? '')))),
                'kota' => $wilayah['KOTA'] ?? ($person['KOTA'] ?? null),
                'kec' => $wilayah['KEC'] ?? ($person['KEC'] ?? null),
                'desa' => $wilayah['DESA'] ?? ($person['DESA'] ?? null),
            ];

            $cid = ($row['KODEAPP'] ?? '').($row['kategori_perangkat_jaringan'] ?? '').($row['kode_kontrol_distribusi'] ?? '').$row['IDPERMINTAAN'];
            $byCid[$cid] = $identity;
            $byRq[$row['IDPERMINTAAN']] = $identity;
        }

        return ['by_cid' => $byCid, 'by_rq' => $byRq];
    }

    /**
     * Cocokkan identitas tiap pelanggan Pop ini ke legacy. Nama yang beda
     * cuma DILAPORKAN (nama sistem sudah dirapikan kapitalisasinya, dan nama
     * beda = tanda pasangan legacy-nya bisa salah) — desa pelanggan itu juga
     * tidak disentuh. Desa dikoreksi di `customers` DAN `customer_addresses`
     * (dua kolom yang dibaca halaman berbeda — lupa satu = data tampil beda).
     *
     * @param  array{by_cid: array<string, array<string, ?string>>, by_rq: array<string, array<string, ?string>>}  $legacy
     * @param  list<array{0: string, 1: string}>  $skipped
     * @return list<array{0: int, 1: string, 2: string, 3: string}>
     */
    private function reconcileLegacyIdentities(Pop $pop, array $legacy, bool $apply, array &$skipped): array
    {
        $villages = Village::query()->with('district.city')->get();
        $changes = [];

        $customers = Customer::query()->with('customerAddress')->where('pop_id', $pop->id)->get();
        foreach ($customers as $customer) {
            $identity = $legacy['by_cid'][(string) $customer->cid]
                ?? $legacy['by_rq'][(string) $customer->old_request_id]
                ?? null;
            if ($identity === null) {
                continue;
            }

            $label = $customer->full_name.($customer->cid ? " ({$customer->cid})" : '');

            if ($this->normalizeLegacyName($customer->full_name) !== $this->normalizeLegacyName((string) $identity['nama'])) {
                $skipped[] = [$label, "nama di sistem beda dari legacy ('{$identity['nama']}') — tidak ditimpa, desa pelanggan ini juga tidak dikoreksi, cek manual"];

                continue;
            }

            if (trim((string) $identity['desa']) === '') {
                continue;
            }

            $village = $this->findVillage($villages, (string) $identity['kota'], (string) $identity['kec'], (string) $identity['desa']);
            if (! $village) {
                $skipped[] = [$label, "desa legacy '{$identity['desa']}' (Kec. {$identity['kec']}, {$identity['kota']}) tidak ada di master wilayah — tidak dibuat otomatis, tambahkan di Master Wilayah lalu jalankan ulang"];

                continue;
            }

            if ((int) $customer->village_id === $village->id) {
                continue;
            }

            $oldVillageName = $villages->firstWhere('id', $customer->village_id)?->name ?? '-';
            $changes[] = [$customer->id, $customer->full_name, $oldVillageName, $village->name];

            if ($apply) {
                // Ambil alamat SEBELUM update customer — CustomerObserver →
                // recalculateCompleteness() melepas relasi customerAddress,
                // akses sesudahnya = lazy load → LazyLoadingViolationException
                // (meledak di apply Caruban asli, 2026-12-03).
                // Hook `saved` CustomerAddress membaca $address->customer —
                // pasang instance yang sama, jangan biarkan lazy load juga.
                $address = $customer->customerAddress?->setRelation('customer', $customer);

                DB::transaction(function () use ($customer, $address, $village) {
                    $customer->update([
                        'village_id' => $village->id,
                        'district_id' => $village->district_id,
                        'city_id' => $village->district?->city_id,
                    ]);

                    $address?->update([
                        'village_id' => $village->id,
                        'district_id' => $village->district_id,
                        'city_id' => $village->district?->city_id,
                        'village' => $village->name,
                        'district' => $village->district?->name,
                        'city' => $village->district?->city?->name,
                    ]);
                });
            }
        }

        return $changes;
    }

    /**
     * Desa di master wilayah dari nama kota/kecamatan/desa legacy. Nama
     * dibandingkan tanpa spasi/tanda baca ("KEDUNG BANTENG" = "Kedung
     * Banteng" = "Kedungbanteng"), kota boleh tanpa awalan "Kabupaten"
     * (legacy "KABUPATEN PONOROGO" vs master "Ponorogo"). Kecamatan WAJIB
     * cocok — nama desa sama ada di banyak kecamatan (Krebet, Gandu…).
     * >1 kandidat = null, tidak ditebak.
     *
     * @param  Collection<int, Village>  $villages
     */
    private function findVillage($villages, string $kota, string $kec, string $desa): ?Village
    {
        $squash = fn (?string $s): string => preg_replace('/[^a-z0-9]/', '', mb_strtolower((string) $s));
        $cityKey = fn (?string $s): string => preg_replace('/^(kabupaten|kab)/', '', $squash($s));

        $candidates = $villages->filter(fn (Village $v) => $squash($v->name) === $squash($desa)
            && $squash($v->district?->name) === $squash($kec)
            && ($kota === '' || $cityKey($v->district?->city?->name) === $cityKey($kota)));

        return $candidates->count() === 1 ? $candidates->first() : null;
    }

    private function normalizeLegacyName(string $name): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', ' ', mb_strtolower($name)));
    }

    /**
     * Nilai kolom Excel menunjuk keluarga kode katalog (persis, varian, atau
     * lewat typo_fix) — bukan teks speed seperti "Up to 45 Mbps".
     *
     * @param  array<string, string>  $typoFixes
     */
    private function looksLikePackageCode(string $value, array $typoFixes = []): bool
    {
        if (trim($value) === '') {
            return false;
        }

        $family = $typoFixes[$value] ?? $typoFixes[preg_replace('/\s+/', '', $value)] ?? preg_replace('/\s+/', '', $value);

        return $family !== '' && InternetPackage::query()->where('package_code', 'like', $family.'%')->exists();
    }

    /**
     * Mode `package_by_price_fallback` (keputusan user 2026-12-03, Siman:
     * "harga menjadi patokan untuk paket"): keluarga kode Excel tidak punya
     * varian seharga itu (Excel "Net165" di 138.000) → paket Home lain yang
     * harganya PERSIS. Prioritas tier: Net{n} → NetP{n} → Net{n}{huruf} →
     * NetP{n}{huruf}; NetTC/NetSo/NetB (TV/bisnis) tidak pernah dipilih —
     * beda layanan, bukan beda harga. >1 di tier yang sama = null (dilaporkan).
     */
    private function resolveHomePackageByPrice(int $nominal): ?InternetPackage
    {
        $samePrice = InternetPackage::query()
            ->where('is_active', true)
            ->where('package_code', 'like', 'Net%')
            ->get()
            ->filter(fn (InternetPackage $p) => abs((float) $p->monthly_price - $nominal) <= 0.004);

        foreach (['/^Net\d+$/', '/^NetP\d+$/', '/^Net\d+[A-Z]$/', '/^NetP\d+[A-Z]$/'] as $tier) {
            $matches = $samePrice->filter(fn (InternetPackage $p) => preg_match($tier, $p->package_code) === 1);
            if ($matches->count() === 1) {
                return $matches->first();
            }
            if ($matches->count() > 1) {
                return null;
            }
        }

        return null;
    }

    private function resolvePop(): ?Pop
    {
        if ($this->option('pop-id')) {
            return Pop::find((int) $this->option('pop-id'));
        }

        if ($this->option('pop-name')) {
            return Pop::where('name', $this->option('pop-name'))->first();
        }

        return null;
    }

    /**
     * @return array{0: array<string, string>|null, 1: list<string>, 2: array<string, string>, 3: array<string, string>, 4: array<string, string|null>, 5: list<string>, 6: array<string, string>, 7: array<string, string>}
     */
    private function loadConfig(): array
    {
        $path = $this->option('config');
        if (! $path) {
            return [[], [], [], [], [], [], [], []];
        }

        $fullPath = str_starts_with($path, '/') ? $path : base_path($path);
        if (! file_exists($fullPath)) {
            $this->error("File config tidak ditemukan: {$fullPath}");

            return [null, [], [], [], [], [], [], []];
        }

        $data = json_decode((string) file_get_contents($fullPath), true);
        if (! is_array($data)) {
            $this->error("File config bukan JSON valid: {$fullPath}");

            return [null, [], [], [], [], [], [], []];
        }

        // Opt-in per region — lihat resolvePackageByFamilyAndPrice().
        $this->packageByExcelPrice = (bool) ($data['package_by_excel_price'] ?? false);
        // Opt-in terpisah supaya region yang sudah jalan (Slahung) tidak
        // berubah perilaku — lihat resolveHomePackageByPrice().
        $this->packageByPriceFallback = (bool) ($data['package_by_price_fallback'] ?? false);

        // CID hasil review admin yang harus dipaksa aktif walau legacy
        // mencatatnya PUTUS/GAGAL. Lihat docblock kelas.
        $this->reactivateCids = array_values(array_filter(array_map(
            static fn ($cid) => trim((string) $cid),
            (array) ($data['reactivate_cids'] ?? []),
        ), static fn (string $cid) => $cid !== ''));

        return [
            $data['name_aliases'] ?? [],
            $data['skip_names'] ?? [],
            $data['package_code_typo_fixes'] ?? [],
            // cid => package_code — koreksi manual yang gak bisa dicocokkan
            // otomatis dari Excel, lewat jalur applyCorrection() yang SAMA
            // (non-prorate). Lihat docblock kelas ini.
            $data['manual_overrides'] ?? [],
            // CID putus langganan manual yang gak bisa dideteksi
            // `--terminate-missing` (pelanggan ADA di baris Excel, tapi admin
            // tahu dari lapangan dia sudah putus). Lihat docblock blok
            // `manual_terminate_cids` di handle(). Dinormalisasi jadi
            // CID => tanggal|null: bentuk daftar ["CID", …] = tanpa tanggal
            // sendiri (pakai --terminated-at), bentuk peta {"CID": "Y-m-d"}
            // = tanggal putus per pelanggan.
            $this->normalizeManualTerminateCids($data['manual_terminate_cids'] ?? []),
            // list CID — dilindungi dari `--terminate-missing` walau tidak
            // ada di Excel (ditagih di luar rekap kolektor). Lihat docblock
            // kelas, blok `--rekap-date` + `keep_cids`.
            $data['keep_cids'] ?? [],
            // harga (string, mis. "115000") → kode paket, untuk baris Excel
            // yang kolom kode paketnya kosong. Lihat docblock kelas.
            array_map('strval', $data['empty_code_price_map'] ?? []),
            // nama Excel persis → CID benar, untuk CID Excel salah tulis
            // yang sudah dicek ke legacy. Lihat docblock kelas.
            $data['cid_fixes'] ?? [],
        ];
    }
}
