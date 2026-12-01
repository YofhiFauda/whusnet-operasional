<?php

namespace App\Console\Commands\Operational;

use App\Enums\InvoiceType;
use App\Enums\WorkflowTransition;
use App\Models\Customer;
use App\Models\CustomerService;
use App\Models\CustomerTerminationReason;
use App\Models\InternetPackage;
use App\Models\Invoice;
use App\Models\PackageCategory;
use App\Models\Pop;
use App\Models\RevenueCategory;
use App\Models\RevenueSubcategory;
use App\Models\User;
use App\Services\CustomerTerminationService;
use App\Services\InvoiceItemBuilder;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Spatie\SimpleExcel\SimpleExcelReader;
use Throwable;

class CustomerPackageReconcileFromExcelCommand extends Command
{
    /**
     * Generalisasi dari command satu-off `app:sambit-okt2026-reconcile`
     * (dibuat 2026-11-02 utk cabang Sambit) — dirubah per permintaan user
     * biar bisa dipakai cabang mana pun yang punya rekap Excel manual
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
     * Setiap cabang punya kuirk beda (nama ditulis bebas kolektor, duplikat
     * nama, typo kode paket) — SATU set alias/skip/typo-fix tidak akan pas
     * dipakai cabang lain begitu saja. Daripada hardcode per cabang di kelas
     * PHP (dan harus bikin file command baru tiap cabang), konfigurasi itu
     * dipisah ke JSON per cabang lewat --config, hasil review manual
     * laporan reconcile cabang itu (JANGAN diisi otomatis dari fuzzy-
     * matching — satu alias salah nempelin harga pelanggan ke orang yang
     * salah). Lihat `docs/database/excel/sambit-okt2026-config.json` sebagai
     * contoh/referensi cabang Sambit.
     *
     * Root cause harga awal (temuan Sambit, kemungkinan berlaku juga cabang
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
     * lintas cabang):** nama yang GAK BISA dicocokkan otomatis (ambigu, salah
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
     */
    private const TERMINATION_REASON_NAME = 'Rekonsiliasi Data Excel';

    /** Tanggal putus yang dicatat di `terminated_at` — lihat validasi di handle(). */
    private ?Carbon $terminatedAt = null;

    protected $signature = 'app:customer-package-reconcile-excel
                        {file : Path Excel sumber (relatif ke base_path, atau absolut)}
                        {--pop-id= : ID Pop tujuan. Wajib kalau nama Pop ambigu/tidak diisi --pop-name}
                        {--pop-name= : Nama Pop tujuan, alternatif --pop-id}
                        {--config= : Path JSON alias/skip/typo-fix/manual_overrides khusus cabang ini (opsional, lihat contoh docs/database/excel/sambit-okt2026-config.json)}
                        {--terminate-missing : Putus langganan pelanggan di Pop ini yang TIDAK ada baris Excel-nya (opt-in, default OFF)}
                        {--rekap-date= : Tanggal rekap Excel disusun (Y-m-d), wajib kalau --terminate-missing. Pelanggan yang aktif SETELAH tanggal ini tidak diputus}
                        {--actor-id= : User id pelaku, wajib kalau --terminate-missing (dicatat di audit log)}
                        {--terminated-at= : Tanggal putus (Y-m-d) yang dicatat di terminated_at. Default = --rekap-date; wajib diisi salah satunya kalau ada pelanggan yang akan diputus}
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

        [$nameAliases, $skipNames, $typoFixes, $manualOverrides, $manualTerminateCids, $keepCids] = $this->loadConfig();
        if ($nameAliases === null) {
            return self::FAILURE;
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

        $actor = null;
        if ($terminateMissing || $manualTerminateCids !== [] || $deactivationRows !== []) {
            $actorId = $this->option('actor-id');
            $actor = $actorId ? User::find((int) $actorId) : null;
            if (! $actor) {
                $this->error('--terminate-missing / manual_terminate_cids / sheet DEAKTIVASI butuh --actor-id yang valid (user id pelaku, dicatat di audit log).');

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

        foreach (SimpleExcelReader::create($fullPath)->getRows() as $row) {
            // Normalisasi key kolom (trim) SEKALI di sini — temuan nyata
            // cabang Caruban: header aslinya "Nama Paket " (ADA trailing
            // space), gak pernah match exact-key 'Nama Paket' di bawah,
            // bikin $kodeRaw diam-diam kosong buat SEMUA baris walau
            // datanya jelas ADA. File excel kolektor beda cabang gak
            // konsisten soal trailing space di header, jangan percaya
            // array_key_exists exact tanpa normalisasi ini lagi.
            $row = array_combine(array_map('trim', array_keys($row)), array_values($row));

            $namaExcel = trim((string) ($row['Nama'] ?? ''));
            // `Harga`/`Nama Paket` adalah nama kolom yang BENERAN jelas
            // (dipakai Caruban & template baru) — diutamakan kalau ADA.
            // `Paket`/`paket` (huruf kecil, nyaris gak kebeda dari `Paket`
            // biasa) nama kolom LAMA peninggalan file Sambit asli, tetap
            // didukung buat file lama yang belum dirapiin. Kalau kolom
            // `Harga` ada tapi isinya bukan harga (misal cabang nulis ulang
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
            // pakai skema LAMA (prefix POP/MiniPOP/Distribusi beda dari CID
            // sistem SEKARANG, karena nomenklatur CID migrasi/rename cabang),
            // tapi nomor urut "RQ+NNNNNN" di buntutnya tetap sama persis.
            // Exact match di atas gagal, coba lagi cuma cocokkan suffix-nya.
            // Kalau suffix ini jatuh ke >1 pelanggan (beda Cabang/Mini POP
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

            // Temuan nyata cabang Caruban: CID di Excel kolektor bisa off-by-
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
            if ($customer && ! $this->namaCocokLonggar($resolvedName, $customer->full_name)) {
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
            // bisa jadi yang isinya KODE ASLI, tergantung cabang: Siman taruh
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
            $customer = Customer::query()
                ->where('pop_id', $pop->id)
                ->where('cid', $cid)
                ->first();

            if (! $customer) {
                $skipped[] = ["[manual_override] {$cid}", 'CID ini tidak ditemukan di Cabang yang dipilih — cek lagi CID-nya atau Cabang yang dipilih'];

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

                if ($customer->cid !== null && in_array($customer->cid, $keepCids, true)) {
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
                $customer = Customer::query()
                    ->with(['customerService.customer', 'portalAccount'])
                    ->where('pop_id', $pop->id)
                    ->where('cid', $cid)
                    ->first();

                if (! $customer) {
                    $skipped[] = ["[manual_terminate] {$cid}", 'CID ini tidak ditemukan di Cabang yang dipilih — cek lagi CID-nya atau Cabang yang dipilih'];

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
                $skipped[] = ["[DEAKTIVASI] {$cid} {$nama}", 'tidak ketemu pelanggan di Cabang ini (CID/nama tidak cocok) — cek manual'];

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

        if ($terminated !== []) {
            $this->newLine();
            $this->warn('Akan Diputus Langganan:');
            $this->table(['Customer ID', 'Nama', 'Tanggal Putus'], $terminated);
        }

        if ($skipped !== []) {
            $this->newLine();
            $this->warn('Dilewati (butuh review manual):');
            $this->table(['Nama Excel', 'Alasan'], $skipped);
        }

        $this->newLine();
        $this->info(sprintf(
            '%s: %d diubah, %d sudah cocok (tidak disentuh), %d dilewati, %d diputus langganan.',
            $apply ? 'Selesai' : 'Dry-run selesai',
            count($changed),
            $unchanged,
            count($skipped),
            count($terminated),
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
     * @return array{0: array<string, string>|null, 1: list<string>, 2: array<string, string>, 3: array<string, string>, 4: array<string, string|null>, 5: list<string>}
     */
    private function loadConfig(): array
    {
        $path = $this->option('config');
        if (! $path) {
            return [[], [], [], [], [], []];
        }

        $fullPath = str_starts_with($path, '/') ? $path : base_path($path);
        if (! file_exists($fullPath)) {
            $this->error("File config tidak ditemukan: {$fullPath}");

            return [null, [], [], [], [], []];
        }

        $data = json_decode((string) file_get_contents($fullPath), true);
        if (! is_array($data)) {
            $this->error("File config bukan JSON valid: {$fullPath}");

            return [null, [], [], [], [], []];
        }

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
        ];
    }
}
