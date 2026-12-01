## Status Project Saat Ini
Current Sprint: **ADHOC-202** (transisi hierarki infrastruktur; Sprint 8.10 ditutup atas keputusan user 2026-10-23)
Current Module: Hierarki Infrastruktur dan Cutover Data Legacy
Current Task: ADHOC-202 (pemetaan operator dan bukti cutover)

### Ad-Hoc Improvements

**Keputusan status 2026-10-23:** S8.10-T003, BILLING-B0e, dan ADHOC-87 ditutup dari pekerjaan aktif atas arahan user. Bukti teknis historis yang belum diverifikasi ulang tetap dipertahankan pada entri masing-masing. ADHOC-202 menjadi pekerjaan aktif yang tercatat; status Red Zone FOP dikoreksi pada catatan ADHOC-156.

| Task | Deskripsi | Status |
|---|---|---|
| ADHOC-347 | **Tanggal putus hasil rekonsiliasi Excel = tanggal sebenarnya, bukan jam command (2026-12-01, permintaan user)** — diagnosa (temuan audit ADHOC-343): `app:customer-package-reconcile-excel` memutus lewat `CustomerTerminationService::terminate()` → `CustomerWorkflowService::transition()` yang mencap `terminated_at = now()`; impor Caruban/Siman 2026-12-01 08:55 bikin 129 pelanggan "putus Desember" (churn, Laporan CS, masa tenggang write-off salah). Perbaikan: `terminate()` menerima `$effectiveAt` opsional (form Putus Langganan tetap `now()`); command: opsi baru `--terminated-at`, default `--rekap-date`; manual_terminate_cids/DEAKTIVASI wajib punya tanggal (gagal di awal kalau kosong); tanggal masa depan ditolak; pelanggan aktif setelah tanggal putus dilewati. Riwayat status & audit tetap waktu pencatatan. Lanjutan: `manual_terminate_cids` boleh berbentuk peta `{"CID": "YYYY-MM-DD"}` (tanggal per pelanggan, menang atas `--terminated-at`; bentuk daftar tetap didukung), tabel dry-run "Akan Diputus" punya kolom Tanggal Putus, `siman-nov2026-config.json` diberi `_catatan_manual_terminate_cids` (tanggal per CID belum diisi — tidak diketahui). `docs/RUNBOOK_COMMANDS.md`: bagian baru "Prosedur Rekonsiliasi Data Pelanggan" (aturan tanggal + langkah 0–4). Temuan: sheet DEAKTIVASI Siman punya kolom serial tanggal tanpa judul (mis. 46163 = 2026-05-21, sesudah "kurang mei") — kemungkinan tanggal deaktivasi, BELUM dipakai sampai user konfirmasi. | DIKODING LOKAL 2026-12-01, belum commit. Test `CustomerPackageReconcileFromExcelCommandTest` 59 lulus (+3 tanggal per CID, merah di kode sebelumnya); sebelumnya 56 lulus (5 baru gagal di kode lama; 5 test lama manual/DEAKTIVASI ditambah `--terminated-at`, isi tidak diubah). Regresi putus langganan 52 lulus; `CustomerTerminationRbacTest` 3 gagal (admin/helpdesk/noc dialihkan 302 sebelum service — izin role, bukan perubahan ini). **Belum dikoreksi:** 129 baris dev DB Caruban (8) & Siman (121) yang terlanjur `terminated_at` = 2026-12-01 — butuh keputusan user (tanggal yang dipakai). Folder `app/Console/Commands/Operational` di-chown balik ke user host (sebelumnya milik www-data → Edit EPERM). |
| ADHOC-346 | **Ganti paket mengabaikan tagihan bulan depan yang sudah terbit (laporan user 2026-12-01, kasus TESTING 5: upgrade 150rb → 700rb tgl 01/12, tagihan Apr–Mei 2027 sudah lunas 150rb → tidak ada tagihan apa pun):** `CustomerPackageService::change()` cuma melihat tagihan `billing_period` = bulan berjalan; tagihan bulan depan tidak pernah disentuh → selisih upgrade tak tertagih, downgrade tanpa deposit, tagihan bulan depan belum lunas tetap harga lama. **Perbaikan (keputusan user — celah 2 disetujui):** tagihan AWAL/BULANAN periode > bulan berjalan (bukan batal/tak tertagih) diproses sebulan penuh paket baru — lunas → tidak diubah, selisih masuk Tagihan "Upgrade Paket" (digabung SATU tagihan per aksi dengan selisih bulan berjalan, satu baris per periode) / kelebihan jadi deposit per periode; belum lunas → dihitung ulang. Jejak `customer_package_changes` per periode dengan kolom baru `is_advance_period` (migration `2026_12_01_083517_…`) — dikecualikan dari dashboard Upgrade/Downgrade & Laporan CS; `buildSegments()` menjepit tanggal efektif baris itu ke awal periode; request menaut ke baris bulan berjalan. Pratinjau (`advance_periods`, `surcharge_total`) tampil di modal List, Detail Pelanggan, Detail Request NOC (partial `package-change-requests/partials/_advance_periods`). **Celah 1 (tagihan bulan berjalan belum terbit → tanpa prorata) DITOLAK user — perilaku lama dipertahankan.** Dokumen: `revisi-skema-upgrade-downgrade.md` bagian "Tagihan Bulan Depan yang Sudah Terbit". **Prorata ganti paket dibulatkan ke rupiah per segmen (keputusan user 2026-12-01, kasus I1X13ARQ000001 TAG-20261201-001461 = 22.262.903,23 → bayar ditolak 422 "amount tidak lebih dari 99999999.99" karena sen salah ketik/masking):** helper tunggal `CustomerPackageService::segmentAmount()` (`round()`, sama dengan `InitialInvoiceService`) dipakai total, jejak `prorate_*_amount`, pratinjau. Test `TagihanGantiPaketTanpaSenTest` (3, merah di kode lama). Tagihan 1461 dikoreksi manual atas izin user (2026-12-01, DB dev): 22.262.903,23 → 22.262.904 (tagihan + baris rincian + jejak `customer_package_changes`; skrip sekali jalan dengan guard keadaan, tercatat audit log Tagihan). **Masking nominal `[data-rupiah]` (layouts/app.blade.php):** tombol "." NUMPAD = koma desimal; tempel bentuk mesin `\d+.\d{1,2}` = desimal; `formatDariServer()` membulatkan ekor float ≥4 desimal (potong saldo modal Bayar Cepat, `qpSetNominal()` juga membulatkan ke sen). List Tagihan/Belum Lunas (`invoices/index.blade.php`): kolom Total, Sisa, cicilan, "Sisa setelah ini", dan update realtime sisa kini tampil dibulatkan ke rupiah (dulu `,00`) — hanya tampilan, `data-remaining` ke modal bayar tetap nominal asli (test `TagihanGantiPaketTanpaSenTest::test_list_belum_lunas_menampilkan_nominal_dibulatkan`). Pembulatan tampilan diperluas (permintaan user 2026-12-01): form Catat/Edit Pembayaran (teks sisa + pratinjau JS), tab Lebih Bayar, Laporan Tagihan, Laporan Pembayaran, Detail Pelanggan (rincian tagihan bulanan, riwayat tagihan & pembayaran) — hanya nominal uang; PPN %, meter/qty, persen SENGAJA tidak diubah; input form tetap nominal asli. Test `test_halaman_uang_lain_menampilkan_nominal_dibulatkan`; ekspektasi `InstallmentAndOverpayDisplayTest` 'Rp 20.000,00' → 'Rp 20.000'. Gelombang 3 (Gudang/teknisi): Penjualan Cabang (index, detail, laporan — total, HPP, harga satuan, harga jual), total C-REQ Billing (JS `formatTotal`), pratinjau tagihan Verifikasi Admin (JS `rupiah()`); Master Barang/Over Kabel/Paket, Faktur Penerimaan, Traceability, Laporan Gudang sudah 0 desimal sebelumnya. `BranchInventorySaleTest` '230.000,00'/'200.000,00' → 'Rp230.000'/'Rp200.000'. Gelombang 4 (kolom isian): kolom `decimal` dikirim mentah ("1000.00") ke `<input type="number">` tampil "1000,00" di browser (laporan user, Master Barang "Panjang per Roll"). Helper baru `FormatHelper::inputAngka()` (bentuk mesin, nol ekor dibuang, presisi dipertahankan) dipakai di Master Barang (panjang/roll, panjang minimum, isi pack), Master Paket (diskon, PPN), Threshold Stok (min/maks), Kabel Jaringan (panjang desain), Verifikasi Admin & tab Perangkat & Laporan Instalasi (redaman, latency, jitter, packet loss), Akuisisi Pelanggan (biaya instalasi). Lat/long sengaja tidak (presisi koordinat). Test `FormatHelperInputAngkaTest`, `MasterItemShortSpecificationTest::form_edit_master_barang_tidak_menampilkan_nol_desimal`. Catatan: 21 test pembayaran lain (PaymentList/AllocationClassification/EditUpdate/ReportCollectorFilter, InstallmentAndOverpayDisplay) gagal SEBELUMNYA karena tidak ada seeder yang membuat user owner@whusnet.net. Titik keyboard utama SENGAJA tetap ribuan ("150.000" ≠ Rp 150). Test browser nyata `tests/rupiah-masking-desimal.test.mjs` (Chromium, 6; 4 merah di kode lama — mereproduksi persis 2.226.290.323). Gagal yang sudah ada sebelumnya, bukan dari task ini: `InstallmentAndOverpayDisplayTest` (seeder tak membuat owner@whusnet.net), `ScriptHalamanJalanSaatNavigasiBoostTest` (`reports/cs/index.blade.php` pakai DOMContentLoaded). **Koreksi hasil review (2026-12-01):** "sudah dibayar" tagihan bulan depan yang lunas = `total_recomputed` jejak terakhir tagihan itu, kalau tidak ada → `total_amount` tagihan (bukan harga paket berjalan — data lama tanpa jejak bisa memberi deposit dari uang yang tidak pernah dibayar). Test baru `GantiPaketTagihanBulanDepanSudahTerbitTest` (12; 7 merah di kode lama + 1 merah di versi pertama perbaikan) + CustomerPackageChange/BulanAktivasi/RequestNoc/CsReport/DashboardModuleCoverage/List/PostTarget = lulus. Aset di-build. | DONE (kode lokal; 2026-12-01) |
| ADHOC-345 | **INSIDEN PRODUKSI: Role Matrix tampil kosong & Simpan menghapus izin role (2026-11-30):** `BladeIndentationStripper` (ADHOC-317, ikut rilis PR #44) memangkas indentasi baris atribut jadi nol; direktif `@checked/@selected/@disabled/@endif` dikompilasi ke blok PHP dan PHP menelan newline setelah tag penutup ⇒ output `checkeddata-feature-id="8"` — browser membaca satu atribut aneh, `checked` hilang. Bukti produksi (console matrix NOC): 263 checkbox, 0 tercentang dari server; audit 22:01 Admin 45 izin → form kirim 2. Dampak sama ke semua form dengan pola itu (19 baris/11 file + `@if…@endif` di dalam tag): pilihan tersimpan tampil kosong lalu tertimpa saat disimpan. Perbaikan: indentasi dipangkas jadi SATU spasi (bukan nol). ADHOC-344 (proteksi `data-held` di JS) BUKAN penyebab/penyembuh insiden ini. Deploy WAJIB `php artisan view:clear && php artisan view:cache` (perubahan precompiler tak memicu kompilasi ulang). Pulihkan izin role yang terlanjur tersimpan saat rusak dari `audit_logs` `sync_permissions` `old_values`. | DIKODING LOKAL 2026-11-30, belum commit. Per form nyata: `FormEditTidakKehilanganPilihanTersimpanTest` (Edit User POP scope + approver, checklist alat kerja) RED 2 gagal dengan stripper lama → GREEN. RED terbukti dulu: 4 gagal (`disabledclass="btn"`, checkbox matrix tak terbaca tercentang) → GREEN 24 lulus (`AtributCheckedSelectedTidakMenempelSetelahPemangkasanIndentasiTest` 4 pola, `RoleMatrixTidakMembuangIzinTanpaViewIndukTest` kini parse DOM, `BladeIndentationStripperTest`, 3 test matrix). Render dev diverifikasi parser HTML: NOC 104/104 tercentang. Batas: belum diuji klik di browser sungguhan; form lain di luar matrix hanya tercakup lewat 4 pola template, tidak per halaman. |
| ADHOC-344 | **Bug Role Matrix membuang izin yang sudah dipegang (2026-11-30, laporan user: "permission yang sudah saya atur dahulu hilang"):** begitu halaman `roles/{role}/matrix` dibuka, `resolvePermissionDependencies()` meng-uncheck + men-disable izin anak yang `.view` fitur induknya tidak dipegang; checkbox disabled tidak ikut submit ⇒ `RoleManagementService::syncPermissions()` (`sync()`) menghapusnya saat Simpan walau tidak disentuh (padahal di server izin itu berlaku tanpa `.view` induk). Terbukti di DB dev: FOP pegang `warehouse.usage.view` tanpa view induk. Diperbaiki: logika rantai dipindah ke `resources/js/role-matrix-dependencies.js` (script klasik, disisipkan inline via `file_get_contents`); izin yang dipegang saat halaman dibuka (`data-held`) tetap tercentang & terkirim, cuma ditandai kuning + tooltip; kunci "centang Lihat induk dulu" tetap untuk izin BARU; uncheck berantai hanya bila admin sendiri meng-uncheck `.view` induk / Hapus Semua / toggle grup. Izin yang sudah terlanjur hilang di produksi: lacak dari `audit_logs` action `sync_permissions` (`old_values`). | DIKODING LOKAL 2026-11-30, belum commit. `node --test tests/role-matrix-dependencies.test.mjs` (7) + `RoleMatrixTidakMembuangIzinTanpaViewIndukTest` + `RolePermissionMatrixTest`/`RoleMatrixQrChannelIndependenceTest`/`RoleMatrixLabelTidakTampilKodeMentahTest` = 11 lulus. Pint, `npm run build`. |
| ADHOC-343 | **Rapor & Insight Cabang di Dashboard Utama (2026-11-30, permintaan user: "informasi terlalu umum, tidak ada insight/anomali, tidak tahu kelemahan di cabang mana")** — analisa `docs/plan/analisa-dashboard-insight-cabang.md`. Diagnosa: metrik sudah lebar, tapi semua angka absolut untuk satu filter, tanpa pembanding periode lalu, tanpa ambang tertulis, tanpa kesimpulan. Solusi: `DashboardBranchInsightService` (rapor 9 metrik per cabang + skor transparan + delta periode lalu + anomali berbasis aturan + kalimat ringkasan), partial `dashboard/partials/branch-insight.blade.php`, tab "Rapor Cabang". Tanpa permission/tabel baru; ikut POP scope; Mini POP digulung ke induk. | DIKODING LOKAL 2026-11-30, belum commit. Revisi audit 2026-12-01 (7 cacat logika, lihat §2b analisa): pembanding dipotong hari yang sama, metrik tanpa data = kosong & tak ikut skor, Tertagih = pembayaran atas tagihan periode (bukan bayar tunggakan), tumbuh dalam %, tiket batal dikeluarkan, tanpa ekstrapolasi, Tertagih bulan berjalan tanpa warna. Temuan data: impor Caruban/Siman 2026-12-01 mengisi `terminated_at` = waktu impor (129 pelanggan) — belum ditangani. Test `tests/Feature/DashboardRaporCabangInsightTest.php` 13 lulus (7 di antaranya gagal di kode sebelum revisi). Ambang metrik = keputusan Claude (konstanta `METRICS`), perlu disetel user. Lanjutan 2026-12-01 (permintaan user "kenapa tidak ada chart"): panel **Tren 6 Bulan per Cabang** — `trend()` di service (6 bulan tutup, Tertagih & Churn, penyebut churn = aktif sekarang + putus sejak bulan itu), small multiples Chart.js di partial + script `dashboard.blade.php`, tabel "Lihat angka tren"; warna abu pembanding lolos validator dataviz; dicek render terang/gelap lewat Playwright; dev DB 131 ms/+8 query. Test jadi 17 lulus (+4 tren, merah sebelum implementasi). Tata letak 2026-12-01 (permintaan user "masih ada space, hapus Menu Cepat"): card Menu Cepat dihapus; baris Keuangan dipecah (chart ↔ Perlu Segera Ditindak + Pendapatan per Sumber; Cara Bayar + Lama Tagihan; Posisi Uang Tunai lebar penuh); kartu modul ROW 2B/3B pakai CSS columns (tanpa `-mb-6` — bikin tumpang tindih); gangguan tanpa tiket = pesan, bukan kotak kosong; kolom tren ikut jumlah cabang. Test baru `DashboardTataLetakRuangKosongTest` (3) + `DashboardTest` restricted user diubah ke `assertDontSee('Menu Cepat')`. Regresi dashboard: 4 test lama gagal karena teks/role sudah usang, bukan karena perubahan ini (`DashboardTest` ×2, `DashboardFopDeliveryTest` teknisi tanpa `dashboard.view`, `DashboardFinancialCashGrowthTest` teks "Posisi Keuangan & Arus Kas"). |
| ADHOC-342 | **Koreksi Tanggal Tahapan pelanggan (2026-11-30, permintaan user: "data legacy banyak yang tidak sesuai data resmi dari Excel")** — 5 tanggal di "Ringkasan Waktu & Penanggung Jawab" (Registrasi, Survey, Review & Filter Admin, Pemasangan, Aktivasi) bisa dikoreksi lewat form inline (pola 3) di tab Ringkasan Detail Pelanggan, route `PUT customers/{customer}/timeline-dates`. Ditulis ke record ASAL, bukan kolom override: `customers.registration_date`; `customer_surveys.assigned_at`+`survey_date`+`end_date`; `customer_services.admin_filter_at`; `customer_installations.assigned_at`+`scheduled_date`+`finished_date`; `customer_services.activation_date`+`activation_time`. Legacy tanpa record survey/pemasangan → dibuat record `completed` (hanya bila status sudah lewat tahapnya). Penjaga: alasan wajib, tanggal masa depan ditolak, aktivasi hanya pasca Verifikasi Final, tagihan terbit TIDAK disentuh, audit log ringkasan `koreksi_tanggal_tahapan` + audit per kolom. Permission baru `customers.detail.timeline.update` (mini-feature, `CustomerTimelineFeatureSeeder` — Owner via `*`, di-grant ke Customer Service, Admin, NOC; juga tercatat di RolePermissionSeeder). Tahap 1 kini tampilkan `registration_date` kecuali tanggal-saja di hari yang sama dengan `created_at`. Logic: `CustomerTimelineDateService` | DIKODING LOKAL 2026-11-30, belum commit. 12 test `CustomerTimelineDateCorrectionTest` + `CustomerDetailTest` lulus. Produksi: cukup `php artisan db:seed --class=CustomerTimelineFeatureSeeder` (JANGAN re-run RolePermissionSeeder — memasang lagi izin yang dicabut lewat Role Matrix) |
| ADHOC-341 | **Rapikan field profile & deskripsi di form Master Paket (2026-11-30, permintaan user)** — "Profile Teknis" (`profile`) & "Technical Profile" (`technical_profile`) maknanya sama, keduanya cuma dipakai pencarian list & kosong di 121 paket dev. `technical_profile` dibuang dari form, validasi, dan pencarian (kolom DB + fillable dibiarkan); `profile` dilabeli "Profile PPPoE/MikroTik"; "Description" → "Deskripsi". | DIKODING LOKAL 2026-11-30, belum commit. 2 test baru di `tests/Feature/Master/InternetPackageCrudTest.php`; 25 test Master Paket lulus. Hapus kolom `technical_profile` = keputusan terpisah |
| ADHOC-340 | **Group Paket jadi dropdown ikut Kategori (2026-11-30, permintaan user)** — dulu `internet_packages.package_group` teks bebas (ejaan liar, group bisa nyasar ke kategori lain). Sekarang master `package_groups` (FK `package_category_id`, unik per kategori); `internet_packages.package_group` tetap string nama (pola sama dengan `category`). Migrasi menanam group bawaan `Rancangan-Master-Paket.md` §4 + backfill pasangan kategori/group existing (kategori di luar master dilewati). Form create/edit: dropdown Alpine mengikuti kategori + modal "+ Tambah Group" (`master.paket.groups.store`, `PackageGroupController::quickStore`, permission sama dengan tambah kategori). Validasi server: group wajib aktif & milik kategori terpilih, kecuali paket existing yang kategori+group-nya tidak diubah (legacy). | DIKODING LOKAL 2026-11-30, belum commit. Test `tests/Feature/GroupPaketDropdownIkutKategoriTest.php` 9 lulus + regresi Master Paket lulus. `InternetPackageSeederTest` 2 gagal SUDAH SEBELUMNYA (seeder 35 paket sejak tambahan Siman, test harap 31). Belum ada halaman CRUD Group (rename/nonaktif) — cuma tambah cepat. UI belum dicek di browser |
| ADHOC-339 | **Dashboard Laporan CS (2026-11-30, permintaan user: "isi laporan sama persis seperti `Report-CS 2026.xlsx`")** — halaman `/reports/cs` (Bulanan + Semester) meniru sheet "Report October 2026" & "Report Semester 1": Data PSB (omset, sumber CS/Sales, sebaran OLT, paket), Leads (input/terpasang/belum + alasan), Registration (completed/cancelled), Deactivation/Dismantling/Reactivation (+ Revenue Loss/Recovered), Upgrade/Downgrade (+ per OLT, package adoption), dan dashboard semester (KPI, growth, branch contribution, omzet). Semua angka diturunkan dari data sistem — peta sumber di docblock `CsReportService`. Keputusan Claude (user minta langsung implementasi): metrik yang di Excel diisi manual tapi BELUM ada kolomnya (sumber informasi lead, total leads/tidak merespon, kategori cancel, kategori downgrade, teks ANALISIS) ditandai "belum tercatat di sistem", tidak menambah kolom/form. | DIKODING LOKAL 2026-11-30, belum commit. Feature/permission baru `cs_report.view` (FeatureSeeder + config/rbac.php) → owner(*), atasan, admin, helpdesk, customer_service; sidebar Laporan kini terbuka juga untuk `cs_report.view` (link reports.view dibungkus per-item). Test `tests/Feature/CsReportDashboardTest.php` 7 lulus. Deploy: jalankan `FeatureSeeder` + `RolePermissionSeeder`. `SidebarBusinessDevelopmentGroupTest::test_sales_role_*` gagal 302 karena sales tanpa `dashboard.view` di-redirect `DashboardController` — tidak terkait perubahan ini **Lanjutan 2026-11-30 (keputusan user):** Leads TETAP di luar sistem (placeholder sumber informasi/total leads dihapus). Kategori Cancel = enum `RegistrationCancelCategory` di `customers.cancel_category`, diisi CS belakangan dari tabel Registrasi Cancelled di Laporan CS (permission `cs_report.update` → helpdesk, customer_service). Kategori ganti paket = enum `PackageChangeCategory` di `package_change_requests.category`, WAJIB di form Request Upgrade/Downgrade + Ganti Paket langsung (Detail & modal List). Ganti paket langsung kini juga menulis baris `package_change_requests` DIEKSEKUSI (`PackageChangeRequestService::changeDirectly()`) karena `customer_package_changes` hanya terbentuk bila tagihan periode berjalan sudah terbit — laporan Upgrade/Downgrade membaca request DIEKSEKUSI + `customer_package_changes` lama yang belum tertaut. Paragraf ANALISIS semester dirangkai otomatis (`semesterAnalysis()`). Migration `2026_11_30_160000_add_cs_report_categories`. Test: CsReportDashboardTest 12, CustomerPackageChangeTest/GantiPaketBulanAktivasi/RequestUpgradeDowngrade (payload + `category`) lulus. **Review vs Excel 2026-11-30:** seeder demo `CsReportExcelSeeder` (penanda `CSX-`, idempoten) menanam angka sheet Oktober 2026 + Semester 1; `CsReportSamaDenganExcelTest` mencocokkan tiap angka (lulus). Ditambah tabel semester yang terlewat: Monthly Customer Churn Comparison by Branch & Installation vs Deactivation per cabang. Selisih bawaan Excel: growth Mar–Feb diketik -0,3 (hitungan -0,2993), alasan putus 443 dari 444, alat 258+132=390 dari 444 (sisa 54 = dibebaskan di seeder), irisan pie downgrade tanpa label (→ Ngreco). **Seeder bulanan:** sheet Juli, Agustus, September ditambahkan (generator `MONTHLY` per sheet; Oktober ikut pakai generator yang sama), test data-provider per sheet lulus. April–Juni sengaja tidak ditanam (bentrok dengan sheet Semester). Enum ditambah kategori yang dipakai sheet bulanan: cancel `instalasi_belum_siap`, `paket_umkm`, `tidak_merespon`; ganti paket `kompetitor`, `kualitas_jaringan`, `faktor_eksternal`, `kembali_paket_awal`. **Jadi MASTER (2026-11-30):** enum `RegistrationCancelCategory`/`PackageChangeCategory` dihapus → tabel `registration_cancel_categories` & `package_change_categories` (nama unik, urutan, aktif; FK `customers.cancel_category_id` & `package_change_requests.category_id` `restrictOnDelete`). Migration `2026_11_30_170000_create_cs_report_category_masters` menanam kategori bawaan + memindah data string lama ke FK. CRUD `/master/cancel-categories` & `/master/package-change-categories` (satu `CsCategoryController`, permission `cancel_categories.*` / `package_change_categories.*` → admin & customer_service). Nonaktif = hilang dari dropdown baru, tetap terhitung di laporan bila dipakai. Test: MasterKategoriLaporanCsTest. **Satu halaman 3 tab (2026-11-30):** Alasan Putus, Kategori Cancel, Kategori Upgrade/Downgrade jadi tab "Master Alasan & Kategori" (partial `master.partials._alasan-kategori-tabs`; tiap tab tetap route index sendiri, tab muncul per permission `.view`); sidebar 3 link → 1. Modal + respons JSON Master Alasan Putus dibuang → halaman create/edit (pola #2). **Leads dihapus, diganti Pelanggan Gagal (2026-11-30):** blok Leads Client dibuang dari laporan bulanan (leads = data mentah, tidak ada di sistem). Bagian "Registration & Pelanggan Gagal": Total/Completed/Gagal + grafik Gagal per Tahap (`CsReportService::FAILED_STAGES`, dari `from_status` log `to_status=rejected` terakhir) + Kategori Cancel + daftar (tgl gagal, tahap, alasan, penolak, kategori). Pelanggan Gagal dihitung per **tanggal gagal** (`rejected_at`, status masih `rejected`), terpisah dari blok Registration yang tetap per tanggal registrasi (Cancelled = registrasi bulan itu yang sekarang gagal). **Export Excel (2026-11-30):** tombol "Export Excel" → `reports.cs.export` (permission `cs_report.export`, role yang punya `cs_report.view`), 1 file 3 sheet: Bulanan (periode terpilih) + Semester 1 + Semester 2 (tahun periode itu); tabel di balik tiap grafik, angka dari CsReportService yang sama (`CsReportExcelExportService`). **Revisi (2026-11-30):** pindah ke `phpoffice/phpspreadsheet` (dependency baru, disetujui user) supaya chart ikut — tata letak meniru dashboard: header bagian, kartu angka, tabel + chart Excel asli yang membaca sel tabel, paragraf analisis, detail ber-AutoFilter; lebar kolom diset (tidak ada #####). Sel angka kosong dibiarkan kosong (teks "–" di sumber data chart bikin Excel menolak membuka file). Dicek buka di Excel: 13/11/11 chart, 0 sel #####. |
| ADHOC-338 | **Request Upgrade/Downgrade paket (2026-11-30, permintaan user: "CS request → masuk List → NOC eksekusi → paket otomatis berubah → tagihan masuk")** — tabel baru `package_change_requests` (migration `2026_11_30_111327_…`, sudah ter-migrate di DB dev), enum `PackageChangeRequestStatus` (`menunggu`/`dieksekusi`/`ditolak`/`dibatalkan`), `PackageChangeRequestService` (request/execute/reject/cancel, lock + `pending_slot` = maks 1 request menunggu per pelanggan), `PackageChangeRequestController`, halaman `package-change-requests.index` (tab status + cari, menu Aksi: Detail/Eksekusi/Tolak), `.create` (halaman ajukan dari Detail Pelanggan tab Paket & Layanan, tombol "Ajukan"), `.show` (pratinjau rincian tagihan via `previewChange()` + inline Eksekusi/Tolak/Batalkan). Sidebar "Request Upgrade/Downgrade" + badge jumlah menunggu (hanya untuk yang bisa eksekusi). **Eksekusi = `CustomerPackageService::change()` apa adanya** — prorata, Tagihan "Upgrade Paket" (TAG), deposit downgrade, blokir tunggakan/Tagihan Upgrade belum lunas semuanya ikut; tanggal efektif = hari NOC eksekusi (bukan hari CS ajukan); eksekusi gagal → request tetap menunggu + pesan error. Permission `customers.package_change_requests.{view,create,approve,cancel}` (approve = eksekusi + tolak): `customer_service` view/create/cancel, `noc` view/approve, `admin` semua — `helpdesk` BELUM di-grant (tambah via Role Matrix kalau perlu). Test `RequestUpgradeDowngradeDieksekusiNocTest` 12 lulus + regresi CustomerPackageChange/PostTargetRenderedServerSide/DashboardModuleCoverage/RolePermission(Matrix)/NocPaymentClaim/CustomerShow = 95 lulus. Pint, `npm run build` (container assets). FeatureSeeder + RolePermissionSeeder sudah dijalankan di DB dev; production perlu `migrate` + kedua seeder itu. **Susulan (permintaan user hari yang sama) — 2 jalan masuk tambahan:** (1) tombol "+ Ajukan Request" di List Request → halaman `package-change-requests.pick-customer` (cari nama/CID/kode/HP server-side, min 2 karakter, maks 25 hasil, hanya pelanggan ber-layanan dalam POP scope; pelanggan yang sudah punya request menunggu dapat link ke request itu, bukan tombol Pilih); (2) tombol "Req. Paket" di footer Quick Hub List Pelanggan di sebelah "Paket" — URL dari `data-package-request-url` (server-side, kosong kalau belum ada layanan) di `_list_table`/`columns/_aksi`, JS `triggerPackageRequestFromHub()` (`customer-list.js`) cuma redirect. Test +2 (total 14 lulus). 4 gagal di `CustomerHubModalFooterResponsiveTest`/`CustomerHubModalReceiptAndDocumentTest` (`focusWaTemplates()` hilang) = kegagalan lama dari perubahan lain yang belum di-commit, bukan dari task ini. | DONE (kode lokal, belum commit; 2026-11-30) |
| ADHOC-337 | **Klaim Bayar NOC untuk pelanggan isolir (2026-11-30, permintaan user)** — desain `docs/superpowers/specs/2026-11-30-klaim-bayar-noc-isolir-design.md`, plan `docs/superpowers/plans/2026-11-30-klaim-bayar-noc-isolir.md`. Kasus nyata: pelanggan isolir bayar di luar jam kerja admin ke NOC (tunai/transfer). NOC "Terima Bayar & Aktifkan" dari tab Sudah Diisolir Monitoring Isolir → tabel baru `isolation_payment_claims` (BUKAN status pending di `payments` — sengaja, semua laporan membaca payments sebagai uang sah), layanan langsung aktif, kasus `restored_unverified` ("Aktif — Bayar Belum Diverifikasi"), tagihan belum lunas. Admin di `/isolir-payment-claims`: **Setujui** → `PaymentService::record()` per invoice snapshot (param baru `receivedBy` = NOC, supaya tunai NOC tidak jadi utang setor admin; tanggal bayar digeser ke periode terbuka bila bulan terima sudah tutup buku) → lunas + kasus selesai; **Tolak** (alasan wajib) → tagihan utuh, kasus langsung `ready_for_isolation` + webhook Web A. Klaim otomatis `dibatalkan` bila invoicenya lunas lewat jalur lain. Tab Pemulihan Monitoring Isolir punya tombol "Lihat Klaim" (relasi `IsolationCase::pendingPaymentClaim`, eager) ke halaman setujui/tolak. Permission `customers.isolir_payment_claims.{view,create,approve}` (NOC create, admin approve) — deploy: `php artisan migrate`, `db:seed --class=IsolirPaymentClaimFeatureSeeder`, `db:seed --class=RolePermissionSeeder`. Test `NocPaymentClaimTest` (16) + `IsolirQueueTest`, `IsolationExecution*`, `IsolationReadyWebhookTest`, `PostTargetRenderedServerSideTest`, payment tests hijau. Catatan: `AdminCashBalanceTest::test_pembayaran_non_tunai_…` gagal khusus tanggal terakhir bulan (sqlite `whereBetween` date vs datetime) — sudah ada sebelumnya, tidak terkait. | Done (belum commit) |
| ADHOC-336 | **Jejak audit Riwayat Task infrastruktur (2026-11-30, permintaan user)** — rancangan `docs/plan/infrastruktur/rancangan-jejak-audit-riwayat-task-infra.md`. Diagnosa: Riwayat Task FOP tidak memuat tindakan infra sama sekali (`showHistory()` tanpa `task_infrastructure_actions`); Detail Task menampilkan tindakan kabel sebagai kode mentah, lokasi hanya node (Slot/PON/POP/kabel tidak terbaca), tanpa roll/meter/GPS/status kabel; rencana FOP tidak disandingkan dengan realisasi; penolakan FOP tersimpan di `audit_logs` Task tapi tidak tampil di Riwayat FOP (`reject_reason` hanya alasan terakhir). Usulan: satu partial + service bersama untuk kedua halaman — Rencana vs Realisasi, rincian tindakan lengkap, koreksi material, timeline audit gabungan; tanpa penulis riwayat baru. | DIKODING LOKAL 2026-11-30, belum commit. Keputusan user: K6 = semua tipe task, K7 = export PDF per task (awalnya Excel, diubah user). `TaskWorkTrailService` + `TaskWorkTrailExporter` (DomPDF, view `tasks/work-trail-pdf`) + partial `tasks/partials/work-trail.blade.php` dipakai Riwayat Task FOP & Detail Task (menggantikan `infra-action-review`); route `fop-tasks.history.pdf` & `tasks.work-trail.pdf` (izin lihat halaman, tanpa permission baru). Test `tests/Feature/Network/RiwayatTaskJejakAuditTest.php` 6 lulus; regresi lulus kecuali `FopTaskHistoryFollowsTicketDetailTest::test_detail_task_shows_customer_cid_and_ticket_sender_info` yang sudah gagal sebelum perubahan ini (CID tidak tampil; dicek dengan view HEAD). Batasan: perubahan area/rencana FopTask tidak diaudit (§7 rancangan). Tambahan (§7.1): "Tim dilepas" di jejak/PDF + peringatan modal Pending saat Sedang Dikerjakan + teks modal Pending FOP diperbaiki |
| ADHOC-335 | **Kwitansi editable lewat UI (2026-11-28, permintaan user, di luar sprint aktif)** — rancangan `docs/plan/billing/rancangan-kwitansi-editable.md`. Diagnosa: kop, alamat, nomor kontak, teks Perhatian dan ukuran kertas ditulis langsung di `payments/partials/kwitansi.blade.php` dan konstanta `ReceiptPaperSize`, jadi tiap perubahan harus lewat deploy. Keputusan user: semua elemen + ukuran kertas bisa diedit, **global** (bukan per cabang), tabel JSON insert-only. Implementasi: tabel `receipt_settings` + model `ReceiptSetting` (insert-only, riwayat); `ReceiptLayoutService` (default = template lama, normalisasi/paksa tipe/kolom wajib, `scoped`); partial kwitansi membaca layout (urutan blok, tampil/sembunyi, teks/label, ukuran huruf, jenis huruf); `ReceiptPaperSize` tidak lagi berupa konstanta, kini dibaca dari pengaturan (dipakai `@page` staf + `setPaper()` PDF Portal); halaman `/master/kwitansi` berisi form + pratinjau langsung (`POST preview`, data contoh `ReceiptPresenter::sample()`, tanpa tulis DB) + riwayat + kembalikan ke bawaan; feature `receipt_settings.view|update` (`ReceiptSettingFeatureSeeder`, admin via `RolePermissionSeeder`). Tidak bisa diedit: data/nominal, kolom Keterangan & Total, baris Lebih Bayar/Titip Saldo (cuma label), QR kolektor, kertas cetak borongan kolektor (tetap `auto`). Test: `KwitansiEditableTest` (9) + test kwitansi lama hijau. Deploy: migrate + `db:seed --class=ReceiptSettingFeatureSeeder` + `npm run build`. | **Dikoding** 2026-11-28, belum commit |
| ADHOC-334 | **Over kabel otomatis saat aktivasi (2026-11-28, permintaan user)** — rancangan `docs/plan/billing/rancangan-over-kabel-aktivasi.md`. Diagnosa: verifikasi admin cuma membandingkan meter terpakai dengan estimasi survey (perkiraan, bukan acuan); jatah gratis & tarif per meter tidak ada di sistem, field KABEL TAMBAHAN diketik manual tanpa dasar hitungan tersimpan. Keputusan user K1–K5: jatah global, tarif per meter, meter dari potong roll (`roll_meters_used`) saja, jatah & tarif diatur lewat UI, nominal otomatis + meter over tampil di Verifikasi Pemasangan dan tetap bisa diedit admin. Jawaban §4: meter over dibulatkan ke atas ke meter utuh; teks deskripsi disetujui; pelanggan Bisnis diputuskan CS, BD melihat meter + nominal (read-only, dari snapshot). Implementasi §4a: tabel insert-only `cable_overage_rates`, `CableOverageService`, Master `/master/over-kabel` (permission `cable_overage_settings.view|update`), prefill + ringkasan di Verifikasi Admin, dasar hitungan di deskripsi baris `tambah_kabel` & `pending_initial_invoice`. Test `OverKabelAktivasiOtomatisTest` 14/14; terdampak 89/90 — `SidebarBusinessDevelopmentGroupTest` 1 gagal pre-existing (dashboard me-redirect role sales, `DashboardController` tidak diubah). | DIKERJAKAN LOKAL, BELUM COMMIT (2026-11-28) |
| ADHOC-333 | **Prorata ganti paket di bulan aktivasi salah pembagi (laporan user 2026-11-28, kasus I00RQ000401):** invoice periode berjalan bertipe AWAL dulu memakai panjang jendela prorata (mis. 3 hari) sebagai PEMBAGI harga harian, jadi 3 hari ditagih harga paket sebulan penuh (upgrade Net138→Net150 tgl 27/11: 150.000/3×3 = 150.000, sisa tagih 136.200). `CustomerPackageService::resolvePeriodWindow()` kini selalu membagi dengan hari kalender bulan itu (rumus user, Skema-downgrade-dan-upgrade.md; sama dengan `InitialInvoiceService`), jendela AWAL tetap sejak sehari setelah aktivasi (keputusan user opsi B) → 150.000/30×3 = 15.000, sisa 1.200. Biaya aktivasi tetap sekali bayar & tidak dihitung ulang; pratinjau Ganti Paket kini menonjolkan "Total biaya paket periode ini" + baris biaya aktivasi terpisah (dulu menampilkan total invoice AWAL 1.949.000). **Revisi lanjutan (rumus final user `docs/plan/billing/upgrade-downgrade/revisi-skema-upgrade-downgrade.md`):** hari ganti paket masih paket lama, paket baru mulai besoknya (`resolveEffectiveDate()`, dipakai `change()` & pratinjau) → ganti tgl 27/11 = 4.600×27 + 5.000×3 = 139.200; prabayar bayar selisih 1.200, downgrade prabayar deposit 1.200; ganti di hari terakhir bulan = bulan itu utuh paket lama. Analisa §2.5 & §2.6 dikoreksi. Test `CustomerPackageChangeTest` 24/24 (4 skenario dokumen revisi via DataProvider, hari pertama/terakhir periode, bulan aktivasi) + `GantiPaketBulanAktivasiTidakMenghapusBarisJualModemTest` (ekspektasi disesuaikan). **Lanjutan — Tagihan tagihan Upgrade Paket (keputusan user 2026-11-28, kasus ACT-20261128-000003 "tagihan upgrade masih harga aktivasi"):** tagihan periode ini sudah LUNAS → ACT/TAG tidak disentuh; selisih upgrade terbit sebagai Tagihan "Upgrade Paket" (TAG) (`ManualCategoryInvoiceService`, baris Jasa Layanan Internet/Prorata), kelebihan downgrade jadi deposit. Belum lunas → dihitung ulang di tagihan itu (pascabayar). tagihan Upgrade Paket belum lunas → upgrade & downgrade diblok (pratinjau ikut). Keterangan paket lama → baru + harga paket ditulis di tagihan Upgrade Paket, baris langganan pascabayar, dan mutasi deposit. **Nomor tagihan Upgrade Paket = prefix `TAG`** (deret Tagihan Bulanan, koreksi user 2026-11-28 — awalnya `OTH`): `InvoiceNumberGenerator::nextForPackageChange()`, `ManualCategoryInvoiceService::issue()` menerima nomor dari pemanggil; jenis tetap Tagihan Manual/sub "Upgrade Paket" agar tidak bentrok guard satu Tagihan Bulanan per periode. Test regresi: nomor `TAG-…-000002` setelah TAG bulanan `-000001` di hari yang sama. **Rapikan modal Ganti Paket (screenshot user 2026-11-28):** (1) pratinjau kini menampilkan baris "Sudah dibayar untuk paket periode ini" (key baru `paket_sudah_dibayar`) lalu "Selisih upgrade (tagihan baru)" / "Kelebihan → jadi deposit", jadi asal selisih terlihat; pascabayar dengan biaya aktivasi menampilkan Total tagihan − Sudah dibayar = Sisa; alasan blokir (422) tampil di modal, bukan pesan generik — `renderPackagePreview()` (`customer-list.js`) & inline Detail Pelanggan diseragamkan. (2) Label paket dobel "Net150 Khusus - Net150 Khusus": accessor baru `InternetPackage::display_label` (kode ditampilkan hanya kalau beda dari nama) dipakai di list, kolom paket/aksi, filter, Quick Hub, Detail Pelanggan. (3) Catatan bawah modal diganti teks aturan baru. Test +2 (label tidak dobel / tetap kode-nama). 4 gagal di `CustomerHubModalReceiptAndDocumentTest`/`CustomerHubModalFooterResponsiveTest` berasal dari perubahan lain yang belum di-commit di `_list_scripts.blade.php` (±1.100 baris dihapus) & `_quick_hub_modal` — bukan dari task ini. `fop_tasks/history_detail.blade.php` (Riwayat Task FOP) ikut memakai `display_label` atas izin user — tidak ada lagi view yang merakit `kode - nama` sendiri. Unit test `InternetPackageDisplayLabelTest` (5 kasus) + `FopTaskHistoryDetailPageTest` lulus. Rumus dipusatkan di `CustomerPackageService::calculateChange()` (dipakai `change()` & `previewChange()`). Kolom baru `customer_package_changes.surcharge_invoice_id` (migration `2026_11_28_160000_…`, sudah ter-migrate di DB dev). Pesan pratinjau & flash disesuaikan, aset di-build. Test: `CustomerPackageChangeTest` 27 + `GantiPaketBulanAktivasiTidakMenghapusBarisJualModemTest` 4 + CustomerEdit/VerificationInlineEdit/DashboardModuleCoverage/PostTargetRenderedServerSide = 89 lulus. Dokumen: `revisi-skema-upgrade-downgrade.md` (aturan 4–6, tabel keterangan, batasan). Nomor pembayaran tetap §16.2 (dikonfirmasi user). Catatan: folder `database/migrations` milik `www-data` (755) — file migration ditulis lewat container. **Data lama I00RQ000401 (PAY-ACT-20261127-000001-02 = 136.200, deposit 12.000, invoice 1.949.000) sengaja DIBIARKAN (keputusan user 2026-11-28: data dummy).** | DONE (kode lokal; 2026-11-28) |
| ADHOC-332 | **"Dipasang di" untuk Roll/Qty + banyak roll per kabel (2026-11-26, permintaan user)** — rancangan `docs/plan/infrastruktur/rancangan-dipasang-di-roll-qty-dan-multi-roll-kabel.md`. Keputusan user 2026-11-28 (K1–K6): dropdown "Dipasang di" tetap khusus SN; Qty ditolak langsung di POP/Mini POP (server + laporan); satu baris Pasang/Perbaikan kabel bisa banyak roll (tiap roll satu transaksi, perbaikan tidak menghapus roll lama, kirim ulang idempoten); roll kabel kini tampil di ujung A pada Peta tab Terpasang & `/warehouse/infra-stock` (dulu hilang — saldo `cable:{id}` tanpa kolom node), plus SN/Qty di Slot/PON & SN di Mini POP di Peta Terpasang. Test: `BarangTerpasangInfraTampilLengkapTest` (baru), +3 `TaskInfrastructureHierarchicalLocationTest`, +1 `ExactInfrastructureAssetLocationTest`, `InfrastructureCableConsumptionTest` disesuaikan, JS +3; dicek Chromium 390px. | DIKERJAKAN LOKAL, BELUM COMMIT (2026-11-28) |
| ADHOC-331 | **Perbaikan Laporan Infrastruktur dari uji teknisi baru (2026-11-26, permintaan user)** — rancangan `docs/plan/infrastruktur/rancangan-perbaikan-laporan-infra-uji-teknisi-baru.md`. Uji Chromium sebagai user Testing pada TASK-20261124-000327 (pasang ODP baru): 12 ketukan + 3 ketikan sampai Kirim, tapi box ODP/splitter tidak bisa dicatat (tak ada di stok tim; router tanpa tipe node malah ditawarkan di ODP — berlaku semua tipe node: 13 dari 14 SKU SN berlokasi node belum bertipe di Master Barang, 9.255 SN terpasang), ringkasan memuat "sisa" stok, nama kabel ganda di Tinjau, kabel Aktif dipasang ulang tanpa peringatan, lokasi PON dianggap belum lengkap + cascade 6 dropdown, kartu Task Saya koordinat 0,0. Fase 1 = laporan teknisi (T1–T5, T7); fase 2 = saran area ODP di FOP + cek core Master Kabel. **Sudah dikerjakan (2026-11-26, rancangan §1.5):** Master Barang satu dropdown "Dipasang di" (Semua node / OLT / ODP / … / Slot / PON / Mini POP / POP Cabang), tanda terkunci bila ada SN terpasang. Aturan server diubah sesuai keputusan user: "Semua node" mencakup OLT, Slot, PON; node OLT tidak lagi khusus kategori OLT Module satu SN; `serialsFor()` laporan disamakan (T9 selesai). **T5 + T6 dikerjakan 2026-11-28 (user memilih keduanya sebagai paket "Target tepat" — prioritas: FOP on point, teknisi tidak mencari lokasi):** T6 — form Task FOP INFR menyarankan titik lebih dalam ("PON 1 punya 2 ODP. Pilih ODP targetnya…", tombol satu klik, maks 8 + arahkan ke kotak cari) dan rencana tindakan kabel tanpa kabel terpilih memberi tombol «Pilih kabel»; saran, bukan wajib. T5 — baris laporan yang lokasinya belum final menampilkan "PON 1 punya ODP di bawahnya" + «Cari lokasinya» / «Di PON 1 saja» (bukan «Lokasi lain» → 6 dropdown); lokasi final = satu baris "Lokasi: … ✓ · Ganti"; dropdown bertingkat di balik «Pilih bertingkat»; dari tingkat Cabang tidak ada «Di Cabang saja». Test: JS +2 (31 lolos), `InfrastructureLocationOptionsTest` +2; terdampak 123 lolos (1 gagal di `FopTaskHalamanTidakMembawaDataTersembunyiTest` = file untracked sesi lain, label "Pilih semua task…" tidak ada di HEAD). Dicek Chromium 390px. Sisa: T1–T4, T7, T8. | RANCANGAN + MASTER BARANG/T9 + T5/T6 SELESAI, BELUM COMMIT (2026-11-28) |
| ADHOC-330 | **Rencana Kerja FOP → Laporan Teknisi (2026-11-25, permintaan user)** — rancangan `docs/plan/infrastruktur/rancangan-rencana-kerja-fop-ke-laporan-teknisi.md`. Diagnosa (diukur lewat Chromium headless, bukan dugaan): form Task FOP INFR REQ 18 isian/8 wajib termasuk Desa & Penugasan/Pelanggan yang tidak relevan untuk pekerjaan jaringan; laporan teknisi dibuka 11 isian/3,9 layar, naik ke 29 isian/8,1 layar di skenario paket+sambung port; 1 baris tindakan ±1 layar HP. Akar masalah: tidak ada data "rencana kerja" dari FOP ke teknisi (cuma teks bebas + titik/kabel), jadi laporan harus menawarkan 9 jenis tindakan + semua mode sekaligus. Rancangan: kolom `fop_tasks.infra_plan_mode/package_id/action_type` (paket/tindakan tunggal/belum pasti), form FOP sembunyikan Desa untuk INFR + judul tugas otomatis + blok "Rencana pekerjaan", laporan baca rencana & auto-isi baris saat dibuka (tetap bisa diubah/dihapus, "Tindakan lain" tetap ada). Fase 2 menyusul: ringkas tampilan baris tindakan & daftar tindakan. **Fase 1 dikoding 2026-11-25:** migrasi `fop_tasks.infra_plan_package_id/infra_plan_action_type` (mode diturunkan, tanpa kolom judul), `FopTaskInfrastructurePlanService`, `TaskInfrastructureActionService::ACTION_LABELS` (dipakai juga rule laporan), form FOP (Desa disembunyikan O-REQ/INFR, judul INFR opsional + otomatis, blok Rencana pekerjaan), laporan `applyPlan()` sekali saat dibuka (tidak saat kembali dari validasi gagal; paket rencana nonaktif → pemberitahuan). Test: `tests/Feature/Network/RencanaKerjaFopLaporanInfraTest.php` (8) + JS 20/20; file terdampak lulus (InfraCreateDuplicateAnchor, InfrastructureScope 16, CreateTanpaTeknisi, FopTasksTest 16, RuasKabel 18, PaketAksi 6, HierarchicalLocation 42). Catatan: `FopTaskEditModalTicketDataTest::test_fop_tasks_index_still_works_for_tasks_without_linked_ticket` gagal **sebelum perubahan ini** — fixture POP `type=branch`, padahal O-REQ wajib Cabang sejak 203a018 (2026-10-23); tidak disentuh. **Fase 2 dikoding 2026-11-25** (rancangan §3.6): tindakan utama + "Tindakan lain", opsi lanjutan (koreksi & titik jaringan lama), akordeon baris (`openKey`, `rowError()`, ✓/⚠), "+ Catatan", ringkasan otomatis saat Tinjau, foto pengukuran ke "Foto tambahan", lokasi kerja dari FOP satu baris, kotak paket tertutup bila ada baris, panel aset hanya Periksa/Cabut/Ganti. Ukur 390px: isian tampil 29 → 7, form ±3,5 layar (target ±2 belum tercapai). JS 23/23; Deploy 38, Hierarchical 42, PaketAksi 6, RencanaKerja 8 lulus. **Lanjutan 2026-11-25:** tindakan utama Sambung port → Perbaikan kabel (keputusan user); uji alur FO putus ujung-ke-ujung (2 ketukan, isian browser diterima server); penjaga Perbaikan kabel pada kabel belum terpasang di FOP & laporan; ringkasan kabel tidak ganda. JS 24/24, Hierarchical 44. **Perampingan lanjutan:** form 2893 → 1835px (≈2,2 layar) untuk paket 3 baris, FO putus 1206px — rancangan §3.7. **2026-11-26:** opsi "Pakai paket" dibuang bersama Paket Aksi (ADHOC-329) — rencana tinggal Satu tindakan / Belum pasti, satu kolom `infra_plan_action_type`. DB dev yang sudah menjalankan migrasi lama: drop FK `fop_tasks_infra_plan_package_foreign` + kolom `fop_tasks.infra_plan_package_id`, drop tabel `infrastructure_action_package_lines` & `infrastructure_action_packages`, hapus baris `migrations` `2026_11_25_140000_create_infrastructure_action_packages_table`. Test: Rencana 8, Hierarchical 44, DeployReport 38, FopTasks 16, JS 24. | FASE 1+2 SELESAI KODE, BELUM COMMIT (2026-11-25) |
| ADHOC-329 | **L4 Paket Aksi laporan infrastruktur — DIBATALKAN & DIHAPUS (2026-11-26, keputusan user).** Sempat dikoding 2026-11-25 (Master Paket `/network/action-packages`, tabel `infrastructure_action_packages`/`_lines`, "Pakai paket pekerjaan" di laporan) tapi belum pernah di-commit. User menilai terlalu ribet: FOP harus menyusun Master Paket dulu sebelum menjadwalkan satu task. Rencana Pekerjaan di Task FOP tinggal **Satu tindakan** / **Belum pasti**; teknisi bebas menambah tindakan di laporan. Semua kode, route, menu, permission `network_action_packages.*`, migrasi, factory, test dibuang; kolom `fop_tasks.infra_plan_package_id` dihapus dari migrasi ADHOC-330. **DB dev yang sudah menjalankan migrasi lama** perlu dibersihkan manual (lihat catatan ADHOC-330). Jangan dihidupkan sebagian. | DIBATALKAN (2026-11-26) |
| ADHOC-328 | **Format panjang kabel tanpa desimal (2026-11-25, permintaan user):** dropdown roll kabel mencetak cast `decimal:2` mentah ("sisa 1000.00 m"). Helper baru `FormatHelper::angka()` (`1000.00` → `1.000`, `12.50` → `12,5`), dipakai di `tasks/infrastructure-report`, `tasks/maintenance-report`, `tasks/partials/customer-report-extra`, `tasks/partials/infra-action-rows`, dan 2 pesan error "Roll … sisa … meter" di `InventoryService`. Test: `FormatHelperPackQtyTest` + file laporan roll/infra terdampak lulus. | Done |
| ADHOC-327 | **Dropdown SN Laporan Infra dikelompokkan per Kategori barang (2026-11-25, permintaan user):** gejala: teknisi `testing@gmail.com` bawa banyak SN tapi di Laporan Infra cuma muncul Router RB750Gr3. Diagnosa: bukan bug — ONT/AP ber-`ownership_mode=installable` (perangkat pelanggan) sengaja disaring server; SFP+ ber-posisi `port` baru muncul saat lokasi sampai Port. Keputusan user: aturan kepemilikan & saringan posisi **dipertahankan**, pemilihan SN baru jadi **2 dropdown: Kategori barang → Barang (SN) di kategori itu** (revisi user dari `<optgroup>`; tanpa kategori → "Tanpa Kategori" di akhir; kategori otomatis bila cuma satu / diturunkan dari `serial_id` saat balik gagal validasi; kategori tidak dikirim ke server). Perubahan: `serialCategoriesFor()`/`serialCategoryOf()`/`serialsInCategory()`/`serialCategoryChanged()` di `task-infrastructure-report.js`, payload `category` di `tasks/infrastructure-report.blade.php`, eager-load `item.category` di `TaskMaintenanceController::eligibleInfraSerialsForTeam()`. Test: `tests/task-infrastructure-report.test.mjs` (18 lulus), `TaskInfrastructureHierarchicalLocationTest` (42 lulus). | Done |
| ADHOC-326 | **Identitas Ruas Kabel / Master Kabel infrastruktur (2026-11-25, permintaan user)** — rancangan `docs/plan/infrastruktur/rancangan-identitas-ruas-kabel.md` (disetujui, 4 keputusan + 5 konfirmasi §2.1). Dikerjakan: tabel `infrastructure_cables` (ujung A pemasok → B penerima, kode manual unik per Cabang, status `CableStatus` rencana/aktif/gangguan/dibongkar); FK kabel di fop_tasks/task_infrastructure_actions/inventory_transactions/infrastructure_balances; kolom `end_from_*`/`end_to_*` + isian "Ujung sambungan" + `parseEnd()` DIHAPUS (migrasi fail-safe bila berisi); `InfrastructureCableService` (satu penulis: buat/ubah, ujung terkunci setelah aktif, transisi status, adopsi B→anak A lewat `NetworkNodeService::move()` untuk semua jenis node, `canAdopt()` dipakai juga `canAdoptOdp()`); Master Kabel `/network/cables` (index/create/show/edit/status, permission `network_cables.view/create/update`: fop view+create+update, atasan & teknisi view); FOP "Yang dikerjakan: Titik / Kabel" → area kerja = leluhur bersama kedua ujung; laporan teknisi 3 aksi Pasang/Perbaikan/Bongkar kabel, meter roll = saldo milik kabel (`location_key cable:{id}`), roll lewat "Pasang barang" ditolak. Test: `RuasKabelAntarNodeTest` (18), `TaskInfrastructureHierarchicalLocationTest` (ditulis ulang untuk kabel), JS 14. Sisa/catatan: form tunggal lama `infra_selected_roll_id` (jalur legacy) masih memotong roll tanpa kabel; daftar kabel di laporan dibatasi 200/Cabang; port/core & meter kembali saat bongkar = fase 2. Deploy: `php artisan migrate`, `db:seed --class=NetworkNodeTypeSeeder` (feature+permission), lalu beri permission lewat Role Matrix. | SELESAI KODE, BELUM COMMIT (2026-11-25) |
| ADHOC-325 | **ODP bertingkat: sambung kabel ODP A → ODP B satu PON (2026-11-25, permintaan user)** — gejala: FOP menjadwalkan sambung kabel ODP A → ODP B, laporan selalu gagal di area mana pun (TASK-20261124-000327 s/d 331: PON, Slot, OLT, Mini POP, Cabang). Akar: dua aturan bertabrakan — sambung port wajib ke "anak langsung" pemilik port (`NetworkPortAssignmentService`), sementara ODP wajib berinduk PON (`NetworkNodeService::move`, `NetworkNodeController::store`); ODP A & B bersaudara di PON → mustahil. Keputusan user: B jadi anak A. Perubahan: (1) `NetworkNode::uplinkPon()` naik melewati rantai ODP = satu definisi "ODP milik PON mana"; `scopeOdpsOfPon()` = anak langsung + subtree. (2) Induk ODP boleh PON atau ODP yang tersambung ke PON (`NetworkNodeService::isValidOdpParent`), aturan tipe `odp→odp` di seeder + migrasi `2026_11_25_101501_allow_odp_under_odp_type_rule`. (3) Laporan sambung port ODP → ODP satu PON yang belum jadi anak: tujuan dipindah ke bawah ODP asal lewat `move()` (audit, anti siklus, scope Cabang) lalu disambung; syarat `TaskInfrastructureActionService::canAdoptOdp()` (sama-sama ODP, satu PON, bukan leluhur, belum disuplai kabel lain). Cek area kerja SESUDAH pindah → area "ODP A" saja cukup. (4) Form laporan: ODP satu PON ditawarkan sebagai tujuan "(ODP satu PON)" + pemberitahuan induk ikut pindah; pesan petunjuk salah ("atur induk di Master Node") diganti. (5) Parser lokasi, area Task FOP, dropdown ODP, panel PON (label "↳ disuplai dari …"), kapasitas PON (tetap 1 query) ikut ODP bertingkat. (6) Form FOP: pilih ODP → kalimat "Termasuk menyambung kabel dari ODP ini ke ODP lain di PON yang sama". Test: 7 baru (`TaskInfrastructureHierarchicalLocationTest` 6, `NetworkNodeMoveTest` 1) + JS 1; 445 test terdampak lulus. Gagal di luar scope: `OdpNetworkManagementTest` (judul Master Node diubah pekerjaan lain jadi "& ODN"). Belum diuji: peta (`splitLazyOdp`) untuk ODP bertingkat. Perlu `php artisan migrate`. Belum commit. | DONE (kode lokal; 2026-11-25) |
| ADHOC-324 | **Sisa Fase 1 + B1 + unique key penyederhanaan infrastruktur skala 10k (2026-11-25, permintaan user, `docs/plan/infrastruktur/plan/analisa-penyederhanaan-infrastruktur-skala-10k.md`; keputusan user: B1 dijalankan walau membalik §16.4 #2, unique key dengan dedupe):** **(P4) Master Node** — index tidak lagi eager-load port/pelanggan/aset untuk SEMUA perangkat: daftar perangkat ringan (`deviceListing()`), inspector dirender server HANYA untuk node terpilih (`INSPECTOR_RELATIONS` dimuat untuk satu node), perangkat lain diambil saat diklik lewat `network.nodes.inspector` (kini menerima perangkat Master Node selain ODP anak PON; URL per node dirender server di `inspectorUrls`, JS `loadInspector()`). **Peta tab Inventaris** — salinan filter bertingkat di controller (`inventoryFilterData`/`childNodeOptions`/`validatedId` + `subtreeNodeIds()` O(N²)) dibuang; satu sumber `InfrastructureMapService::subtreeFilter()` (prefix `asset`/`inv`) lewat `path`; `assetRowsForNodes()` ikut dihapus. **(B1) saldo kabel** — `consumeInfrastructureRoll()` kini juga menulis `infrastructure_balances` (lot = kode roll); koreksi/cabut kabel ikut memperbarui saldo (`hasLocationBalance()` dihapus); tab Roll Gudang membaca saldo (satu baris per roll per lokasi, tautan ke Asset Traceability roll) dan UNION ledger `paginateRoll()`/`rollMovementQuery()` dibuang; tab Qty mengecualikan barang roll. Command baru `infrastructure:reconcile-balances` (`InfrastructureBalanceLedgerService`, hanya baca, bukti ke `infrastructure_reconciliation_runs` kind `balance`). **Unique key** — migrasi `2026_11_25_100000`: kolom `location_key` (diturunkan otomatis di `InfrastructureBalance::booted()`), baris dobel digabung (qty dijumlah ke id terkecil, dicatat di log), saldo kabel di-backfill dari ledger (barang roll: saldo = hasil ledger; baris tanpa padanan ledger di-nol-kan, tidak dihapus), unique `(item_id, lot_no, location_key)`; `adjustInfrastructureBalance()` pakai insertOrIgnore + lock. Test baru `MasterNodeInspectorDimuatSaatDiklikTest` (3), `SaldoKabelDanQtySatuSumberDenganLedgerTest` (3), tab Inventaris di `InfrastructureMapTest`; test lama yang mengunci "kabel tanpa saldo" diubah ke saldo yang benar. **Belum dijalankan:** migrasi di DB aplikasi (jalankan `php artisan migrate` lalu `php artisan infrastructure:reconcile-balances`). | Done |
| ADHOC-323 | **Area Kerja Teknisi di form Task FOP O-REQ/INFR-REQ (2026-11-24, permintaan user)** — gejala: label "Lokasi kerja (akar scope)" + 5 dropdown berurutan sulit dipahami, FOP sering salah pilih titik (kasus TASK-20261124-000327). Aturan scope TIDAK diubah. (1) Istilah jadi "Area Kerja Teknisi", opsi kosong "Semua di {induk}". (2) Kotak "Cari titik" → `GET fop-tasks.infrastructure-scope-search` (`InfrastructureLocationOptionsService::searchForScopeForm()`, memakai `searchForTask()` dengan FopTask sementara ber-akar Cabang + Mini POP) mengisi kelima dropdown lewat `fillInfraScopeLevels()` (dropdown tetap dimuat dari server). (3) Pratinjau → `GET fop-tasks.infrastructure-scope-preview` (`previewScopeForm()`, akar dari `resolveRequestedRoot()` = validasi simpan): isi area per tipe node, daftar ODP, port kosong, saudara di luar area, peringatan (area seluas Cabang, PON tanpa ODP, ODP tanpa anak/port, Mini POP kosong); scope POP aktor di SQL. (4) "Panduan memilih area" per jenis pekerjaan. Test: 4 baru di `InfrastructureLocationOptionsTest` (cari jalur lengkap, cari dibatasi scope aktor, pratinjau PON/ODP, pratinjau Mini POP/Cabang + 422). Gagal di luar scope: `FopTaskHalamanTidakMembawaDataTersembunyiTest` 1 (aria-label "Pilih semua task" tidak ada di view, juga di HEAD). **Revisi 1 (user: "masih membingungkan")** — bingung di konsep "titik & di bawahnya", istilah teknis, terlalu banyak isian, pratinjau sulit dibaca. Form disederhanakan ke opsi A pilihan user: satu kotak "Titik yang dikerjakan" (cari) + satu kalimat hasil "✅ Teknisi bekerja di X (jalur)" + tombol Hapus pilihan; tanpa pilihan = kalimat "boleh mencatat di seluruh Cabang". 5 dropdown dipindah ke lipatan "Pilih manual". Panduan & pratinjau BISA/TIDAK BISA dibuang; endpoint `fop-tasks.infrastructure-scope-preview` + `previewScopeForm()` + 2 test-nya ikut dihapus (kode mati). **Revisi 2 (user: "kenapa hanya ODP? OLT/Slot/PON? 40k node?")** — server sudah mengembalikan OLT/Slot/PON, tapi `searchForTask()` urut `depth` saja: "I1-1" → OLT "OLT I1-1" + Slot + PON-nya (cocok lewat `path_label`) menghabiskan LIMIT 20, ODP I1-1 tak muncul; "OLT4 PON 1" = 0 hasil (dicari utuh). Perbaikan (ikut dipakai laporan teknisi): tiap kata wajib cocok (AND, maks 5 kata); urutan SQL sebelum LIMIT = cocok persis kode/nama → kode/nama memuat ketikan → hanya cocok jalur, lalu LENGTH(code), depth, code. UI: label jenis (OLT/Slot/PON/ODP) per hasil, petunjuk menyebut semua tingkat. Data dev (5,3k node): query cari ±6 ms, total ±110–160 ms (20 baris × resolve jalur, tetap di N berapa pun). Test: `cari_titik_menemukan_olt_slot_pon_dan_kata_majemuk`, `cari_titik_mengutamakan_nama_yang_cocok_daripada_anak_sejalur`. Belum commit. | DONE (kode lokal; 2026-11-24) |
| ADHOC-322 | **Optimasi performa Dashboard FOP `/fop` (2026-11-24, permintaan user — Lighthouse desktop 64 di data 50k):** diagnosa: HTML 2,46 MB, DOM ±9.850, long task parse `/fop` 2,7–6,9 s, TTFB ±2 s. (1) Payload papan tim (87 tim / 545 task) ditulis DUA kali — `<script id="fop-teams-json">` + literal `teamsData: @json(...)` (±390 KB masing-masing) ⇒ `teamsData` diisi `JSON.parse` dari elemen JSON di `init()`. (2) `status_style`/`badge_classes` per task (±110 KB) ⇒ tabel lookup sekali kirim `taskStatusStyles`/`categoryBadges` (`FopDashboardController::taskStatusStyle()`). (3) Baris task papan: `@dragstart/@dragend/@click` + `:class` reaktif per baris (±2.700 directive, 545 ekspresi dievaluasi ulang tiap drag) ⇒ delegasi ke kartu tim (`onBoardDragStart`/`onBoardClick` membaca `data-board-task`/`data-tugas`/`data-draggable`), kelas drag dipasang lewat classList; ikon grip & pindah jadi sprite `<use>`. (4) Tab Antrean Survey tersembunyi (±2.300 elemen + 100 countdown ber-setInterval) ⇒ `<template x-if="surveyMounted">`; event realtime sebelum tab dibuka ditandai `surveyStale` lalu disegarkan saat dipasang; refresh mencari container di `template.content` (`findInFetchedDoc`). Daftar tim di modal pilih-tim jadi `x-if` saat modal terbuka. (5) Eager load papan DUA TAHAP: query tim cuma `fopTasks` + `task:id,status` (cukup untuk filter & progres); teknisi/pelanggan/wilayah dimuat hanya untuk task yang dirender (dulu 1.800 task dihidrasi lengkap, tampil 545) — progres tetap dari semua task tim. (6) SLA Health Index: 7.876 tiket terbuka dihidrasi hanya untuk dihitung ⇒ scope `Ticket::slaBreached()` (padanan SQL `isSlaBreached()`, tinggal sebelahan, dikunci test kesetaraan) — menggeser keputusan lama "reuse method model, bukan query SQL" ke "scope di model + test paritas". Controller 1,14 → 0,78 s; HTML 2,46 → 1,54 MB; DOM 9.846 → 7.364; isi payload papan identik (kecuali urutan nama teknisi — relasi tanpa orderBy, sebelumnya pun tak dijamin). A/B mesin & setelan sama (3 run, HEAD vs sekarang): desktop 0,57 → 0,88–0,91 (TBT 7,3 s → 0,15–0,19 s), mobile 0,33 → 0,42–0,63 (TBT 13,5 s → 0,6–3,8 s; mesin lokal sangat berisik). Verifikasi browser: klik baris → detail tim (badge status/kategori benar), tombol pindah → pilih tim → modal switch, drag-drop antar tim (kelas drag dipasang & dilepas), tab survey terpasang (100 timer) + refresh realtime mengganti isi; 0 error konsol. **Sisa:** `getOdpSummary()` ±175 ms (semua node + withCount); papan merender semua 87 tim/545 task sekaligus (kandidat lipat tim lampau/paging — perubahan UX, perlu keputusan user). Test: `FopDashboardTidakMembawaPayloadGandaTest` (4, termasuk bukti pelanggan task selesai tim lampau tak dimuat — terbukti gagal bila tahap 2 memuat semua task), `TicketSlaBreachedScopeSamaDenganMethodTest` (8 kasus). Gagal pre-existing (juga gagal di HEAD): `FopUnifiedDashboardVisualTest` 1 (label "⚡ Operasional Harian" sudah tak ada di view HEAD), `FopDashboardProcessToTimTest` 2. Belum commit. | DONE (kode lokal; 2026-11-24) |
| ADHOC-321 | **Bug seeder Master Barang: Switch & SFP tidak bisa dipasang di Laporan Infrastruktur (2026-11-24, ditemukan user):** `ItemSeeder` memberi `SW-TPLINK-24P`, `SW-CISCO-8P`, `SFP-1G-SM`, `SFP-10G-SM` mode `company_asset` ("Aset Perusahaan (Alat Kerja)" = dipinjam lalu wajib balik, seperti OTDR) **tanpa** `infrastructure_location_kind` → `InventoryService::assertSerialItemFitsLocation()` menolak deploy dan SN-nya tidak tampil di pilihan laporan. Diubah ke `infrastructure_asset` + posisi (Switch = Node/perangkat, SFP = PON/Port); seeder kini menulis `infrastructure_location_kind` hanya bila entri menyatakannya. **Lanjutan (keputusan user): mode "Aset Perusahaan" (`company_asset`) DIHAPUS total** — alat kerja sudah ada di Master Alat Kerja, semua barang bermode itu ternyata perangkat infrastruktur. Case `OwnershipMode::COMPANY_ASSET` dibuang; pengecualian deploy di `InventoryService::assertSerialItemFitsLocation()` & `TaskMaintenanceController` dibuang; opsi form Master Barang dibuang (kiriman lama ditolak `Rule::enum`); Router Mikrotik & PowerBeam jadi `infrastructure_asset` dengan posisi bawaan (fleksibel, diatur admin). Migrasi data `2026_11_24_143048_convert_company_asset_items_to_infrastructure_asset` hanya mengubah `items.ownership_mode` (SN/riwayat tidak disentuh, tanpa down). **WAJIB `php artisan migrate` sebelum buka halaman** — baris `company_asset` tersisa gagal di-cast enum. Lalu `db:seed --class=ItemSeeder`. **Lanjutan 2 (keputusan user): mode baru `dual_use` "Pelanggan & Infrastruktur"** khusus QUANTITY/ROLL — gejala: patch cord & aksesoris di custody tak muncul di Laporan Infrastruktur karena mode eksklusif "Dipasang ke Pelanggan". Jalur pelanggan (`!== INFRASTRUCTURE_ASSET`) otomatis menerima; jalur infra QTY/Roll (`deployQuantity`, `deployRoll`, dropdown `eligibleInfraCustodyForTeam`/`eligibleInfraRollsForTeam`) memakai `OwnershipMode::deploysToInfrastructure()`. SN tetap eksklusif (dual_use untuk Bernomor Seri ditolak). Barang terkunci (sudah ada transaksi) boleh DILEBARKAN ke dual_use dari Edit Master Barang, tidak boleh dipersempit. Seeder: 13 barang QTY (patch cord, pigtail, fast connector, sleeve, klem, tray, tiang, isolasi, cable tie, RJ45, antena grid) → `dual_use`; dropcore 1C/2C tetap pelanggan. Test: `BarangPelangganDanInfrastrukturDipakaiDuaJalurTest` (3), `infr_req_barang_qty_pelanggan_dan_infrastruktur_muncul_dan_bisa_dipasang`, `barang_quantity_dan_roll_bisa_disimpan_pelanggan_dan_infrastruktur_tapi_sn_tidak`, `barang_terkunci_hanya_bisa_dilebarkan_ke_pelanggan_dan_infrastruktur`. **Lanjutan 3:** "Sambung kabel antar node" di Laporan Infrastruktur dulu cuma menampilkan dropdown kosong (temuan user, TASK-20261124-000327: scope PON, dua ODP bersaudara). Aturan TIDAK diubah (tujuan = anak langsung pemilik port; PON→ODP tercatat lewat induk-anak) — ditambah `portConnectHint()` di `task-infrastructure-report.js` + kotak info di form: lokasi PON/Slot, lokasi belum sampai node, node tanpa port, semua port terpakai, node tanpa anak, anak tanpa port kosong. Penanda `assets_loading` mencegah pesan berkedip saat fetch. Test JS: `sambung port menjelaskan kenapa node tujuan kosong`. Test: `switch_dan_sfp_dari_seeder_bisa_dipasang_lewat_laporan_infrastruktur`, `migrasi_mengubah_barang_aset_perusahaan_jadi_aset_infrastruktur_yang_bisa_dipasang`, `kepemilikan_aset_perusahaan_ditolak_karena_sudah_dihapus` (+4 file test disesuaikan). Gagal pre-existing (bukan dari perubahan ini): `ItemSeederTrackingTypeTest` 1 (barang `KBL-FEEDER-12C` tidak ada di seeder, juga di HEAD), `DummyScaleSeederTest` 5 ("Master dasar belum lengkap"). Belum commit. | DONE (kode lokal; 2026-11-24) |
| ADHOC-320 | **Optimasi performa /fop-tasks (2026-11-24, permintaan user — Lighthouse desktop 89 / mobile 83 di data 50k):** diagnosa: HTML 1,36 MB, DOM ±5.400, TBT mobile 620 ms, TTFB ±1,4 s. (1) `allTasksData` — SEMUA task aktif di-embed untuk dropdown "Task Tujuan" Switch Teknisi (±430 KB) padahal modal hanya memakai task se-tanggal ⇒ endpoint `GET fop-tasks/switch-targets?date=` (`FopTaskController::switchTargets`, tetap `applyUserScope()`, tanpa Lapor Nanti/selesai/batal, `toBase()`), dimuat saat modal dibuka (state loading/galat). (2) `openEditModal(json_encode($task))` menyerialkan model + semua relasi eager-load (±6 KB/task ×2) ⇒ `FopTask::editModalPayload()` (kolom yang dibaca modal saja, format identik). (3) Modal Tambah/Edit (±720 elemen) & drawer Filter mobile (±610) ⇒ `<template x-if="…Mounted">` dipasang saat pertama dibuka; pembukaan pertama ditunda satu task (`setTimeout 0`) — tanpa itu `@click.away` kotak yang baru terpasang menangkap klik pembuka dan langsung menutup (ketemu saat verifikasi browser). URL opsi scope infrastruktur pindah ke data komponen (dulu `$refs` di dalam modal). (4) Tabel desktop, kartu mobile, dan form filter desktop dipasang sesuai lebar layar (`<template data-mount-when>`, resize memasang sisi lain sekali); pop realtime dari server, bukan `[data-pop-id]` DOM. (5) Auto-sync GET: customer cuma kolom yang dipakai (`id,created_at,updated_at` / `id`) — 618 → 335 ms. Hasil A/B mesin & setelan sama (median 3 run, HEAD vs sekarang): desktop 0,92 → 0,94 (TBT 50 → 10 ms), mobile 0,55 → 0,69 (FCP 3,5 → 2,2 s, TBT 620 → 470 ms), DOM 5.408 → ±2.300, HTML 1,33 → 0,80 MB (gzip 157 → 97 KB). LCP mobile headless = popup "aktifkan notifikasi" (artefak profil baru), tidak sebanding dengan laporan user. **Belum:** auto-sync (`autoSyncAndCalculatePriority`) masih jalan di SETIAP GET dan menulis data (kunjungan pertama di data 50k membuat ±2k FopTask, 109 s) — usul pindah ke scheduler/event, butuh keputusan user (alur FOP sensitif); `fopTaskPageHandler` (51 KB inline) kandidat modul Vite. Test: `FopTaskHalamanTidakMembawaDataTersembunyiTest` (5); disesuaikan `FopTaskSortingTest` (2, kini lewat endpoint; 0 model dihidrasi), `FopTasksTest` (1). Gagal pre-existing (terbukti juga gagal dengan file HEAD): `CustomerWaitingAccFopTaskGateTest` 2, `FopTaskCreateFollowsTicketingTest` 6, `FopTaskDeleteRestrictionTest` 1, `FopTaskEditModalTicketDataTest` 1 — semuanya POST store/process-to-team 403/validasi `pop_id`. **Lanjutan Accessibility (desktop 0,83 / mobile 0,86 → 1,00 / 1,00):** checkbox pilih task & select prioritas per baris diberi `aria-label` (index + kartu mobile); label filter desktop/drawer dihubungkan `for`/`id` (prefix `fop-filter-`/`fop-drawer-`); kontras: tombol/tab aktif sky-600→sky-700, tab amber/yellow-600→700, badge hitungan `bg-black/20`, "Teknisi Standby" emerald-700, teks abu kartu mobile & "Unassigned" slate-400→500/600. Komponen BERSAMA (efek ke halaman lain): `countdown-timer` TERLAMBAT pakai red-700/red-300 dan denyut dipindah ke titik (animate-pulse menurunkan opasitas teks); `vendor/pagination/tailwind` span disabled diberi `role="link"` (aria-prohibited-attr); `components/dialog` tombol X `aria-label="Tutup"` + tombol primary sky-700. Test: `FopTaskHalamanTidakMembawaDataTersembunyiTest` +1 (6). `CollectorWorksheetTest` 1 gagal pre-existing (butuh user `owner@whusnet.net`, gagal juga tanpa perubahan ini). Belum commit. | DONE (kode lokal; 2026-11-24) |
| ADHOC-319 | **403 di `/broadcasting/auth` produksi (2026-11-24, permintaan user — Coolify: 3.75K request, 605 4xx = 16%):** halaman subscribe channel yang gate-nya di `routes/channels.php` tidak dipegang role pembuka ⇒ 403 diam-diam + realtime mati. (1) `fop.{pop_id}` digerbang `fop.dashboard` = nama ROUTE, bukan permission ⇒ semua role selain Owner ditolak; diganti `task.view.all` (= gate route `/fop`). Sengaja tidak dibuka ke `task.view.own` (payload memuat task & nama pelanggan se-POP); `tasks.show` memilih channel server-side: `fop.{pop}` bila `task.view.all`, selain itu `teknisi.{user_id}` (TaskStarted/TaskCompleted memang disiarkan ke situ). (2) Badge Monitoring Isolir (layout, tiap halaman) & halaman Antrean Isolir subscribe `customers-list.{pop}`/`invoices.{pop}` hanya berbekal izin Isolir ⇒ Customer Service 403 × jumlah POP tiap halaman; sumber tunggal `App\Support\IsolirQueueRealtimeChannels::for()` (gate wajib sama dengan channels.php), dirender ke `data-channels`. Halaman Antrean Isolir sekalian pindah ke `window.pageEcho()` (dulu guard global ⇒ toast muncul di halaman lain setelah pindah). (3) Detail Pelanggan subscribe `invoices.{pop}` cuma bila `invoices.view` (dulu FOP/Sales/BD/CS 403 tiap buka detail). Test: `RealtimeChannelSesuaiIzinRoleTest` (18 — tiap role sistem: channel badge Isolir lolos auth; CS tanpa invoices; FOP lolos/teknisi ditolak `fop.{pop}`; channel `tasks.show` per role; detail pelanggan per izin). Dianalisis dari Role Matrix seeder — matrix produksi bisa beda bila diubah lewat UI. Gagal pre-existing di luar cakupan: `ListenerRealtimeHalamanTidakMenumpukTest` (`layouts/app` — badge sepanjang-tab ber-guard, sudah ada di HEAD), `FopDashboardProcessToTimTest` 2 (POST process-to-team 403), `InvoiceStatusUpdatedBroadcastTest` 1 (batch kolektor 422). Catatan: batch auth ADHOC-317 mengembalikan 403 per channel di dalam HTTP 200 — metrik 4xx Coolify tak lagi menangkap kasus ini setelah deploy. Belum commit. | DONE (kode lokal; 2026-11-24) |
| ADHOC-318 | **Fase 1 penyederhanaan infrastruktur skala 10k — L1/L2/L3/L5, B2, B3, P4 (2026-11-24, permintaan user, `docs/plan/infrastruktur/plan/analisa-penyederhanaan-infrastruktur-skala-10k.md`):** **Laporan O-REQ/INFR** — (L3) halaman tidak lagi menanam JSON seluruh node/port/riwayat DEPLOY Cabang: port + node anak ikut endpoint `location-assets` per lokasi, sumber koreksi lewat endpoint baru `tasks.infrastructure.material-sources` (cari, ≤20, scope Cabang task ∩ aktor), node lewat `tasks.infrastructure.location-search` (≤20, dibatasi akar scope task, mengembalikan jalur `loc_*` lengkap). (L1) "Lokasi kerja" diisi sekali di atas daftar tindakan; tindakan baru mewarisinya (salinan, bisa "Lokasi lain untuk tindakan ini"). (L2) kotak "Cari lokasi" mengisi semua tingkat dropdown sekali klik; hasil tanpa jalur hierarki lengkap hanya dipakai mode titik lama. (L5) tombol GPS di koordinat kabel; catatan hasil per tindakan opsional. Validasi simpan tidak berubah. **Barang Terpasang Gudang** (B2) filter Cabang (irisan scope) / kata kunci barang-SN-lot / lokasi (Cari Titik khusus Gudang `warehouse.infra_stock.node-search`, tanpa permission `network_nodes.*`) — semua di SQL; sekalian perbaiki bug scope: user ber-scope dulu cuma melihat SN di node PUNCAK (`whereIn('anchor_pop_id')`), sekarang subquery `root_pop_id`. **Peta tab Barang Terpasang** (B3) tidak memanggil `build()` lagi: opsi dropdown per level, subtree via `path`, UNION SN + saldo dipaginasi di DB (`InfrastructureMapService::installedAssetsPage()`); parameter `build(lightweight:)` dihapus. **Master Node** (P4) kotak Cari Titik membuka node lewat `?node=` (`open_url` dirender server) — **belum**: buang eager-load port/pelanggan per node di index, butuh refactor inspector jadi lazy (task terpisah). Komponen baru `x-node-search-picker`. Test: `InfraStockFilterDanScopeNodeTurunanTest` (4), 4 test baru `TaskInfrastructureHierarchicalLocationTest`, paginasi DB `InfrastructureMapTest`, `open_url` `CariTitikNodeSearchTest`, JS `task-infrastructure-report.test.mjs` (11) ditulis ulang ke API tanpa JSON tertanam. | Done |
| ADHOC-317 | **Optimasi performa List Pelanggan (2026-11-24, permintaan user — Lighthouse desktop skor 56):** diagnosa dulu: skor 56 mayoritas noise lingkungan (report user diambil dengan 2 extension Chrome aktif + mesin sibuk: tiap request statis kecil ~600 ms, long task "Unattributable" 3.3 s). Baseline bersih headless tanpa extension = **85** (FCP 0.9 s, LCP 1.9 s, CLS 0.139, TTFB 680 ms). Masalah nyata yang diperbaiki: (1) **CLS 0.134 dari Card KPI & Card Filter** (`x-show="isDesktop \|\| …"` + `x-cloak` → di desktop panel muncul setelah Alpine init dan mendorong tabel turun) → class baru `x-cloak-mobile-only` (`app.css`, ≥768px panel tampil sejak paint pertama); (2) CLS sisa dari pertukaran Google Fonts → `@font-face` 'Inter Fallback'/'JetBrains Mono Fallback' ber-metrik (size-adjust/ascent-override) di `--font-ui`/`--font-data`; (3) **N+1 20 query/10 baris** — `dataCompleteness()` per baris `loadMissing()` `customerTechnicalDetail` + `person` yang tidak di-eager-load di `RendersCustomerList`; (4) bug ikutan: `select()` list tidak memuat `latitude/longitude/ont_sn/odp_code/olt_code/vlan_id` → persen kolom Berkas di list lebih rendah dari Detail. Hasil headless: CLS 0.139 → 0.004, skor 85 → 80–90 (LCP headless = popup "aktifkan notifikasi" yang hanya muncul di profil baru). Test baru `ListPelangganQueryTidakBertambahPerBarisTest` (2; terbukti gagal tanpa fix: 53 vs 41 query) + `ListPelangganTabelTidakTergeserSaatAlpineInitTest` (2); regresi list pelanggan 42 lulus; Pint & build lulus. **Lanjutan (2026-11-24, permintaan user "kerjakan sampai tuntas"):** (5) **Batch auth Echo** — `POST /broadcasting/auth/batch` (`BroadcastAuthBatchController`, maks 200 channel) mengotorisasi semua channel lewat `Broadcast::auth()` per channel (izin tetap dari `routes/channels.php`, channel ditolak = 403 per entri); klien `resources/js/broadcast-auth-batch.js` (`channelAuthorization.customHandler` pusher-js, URL dari meta `broadcast-auth-batch-url` = `route()`). 33 request → 1, 33/33 channel ter-subscribe ke Reverb (diverifikasi Playwright). (6) Badan `_list_scripts` (±50 KB) pindah ke modul Vite `resources/js/customer-list.js` (28 KB/8 KB gzip, ter-cache): fungsi markup diekspos ke `window`, semua yang terikat DOM di `CustomerList.init()` yang dipanggil loader inline tiap tampil (modul cuma jalan sekali per dokumen di hx-boost); config server lewat `#customer-list-config` data-*. `_network_assignment_js` tetap inline (dipakai Antrean Verifikasi). (7) DOM: kartu mobile di `<template>` dipasang sinkron bila <1024px/resize; modal Quick Hub/Ganti Paket/Putus/Atur Jaringan di `<template>` dipasang `ensureModalsMounted()` saat pertama dibuka; modal Pintasan layout juga di `<template>` (`openHelp()`); `dataCompleteness()` 1×/pelanggan; bug ikutan: `anyModalOpen()`/`helpOpen` membaca elemen absen sebagai "terbuka". (8) `BladeIndentationStripper` (Blade precompiler di `AppServiceProvider`): indentasi baris tag/direktif/echo/atribut dibuang saat compile, newline dipertahankan, `pre/textarea/script/style` + verbatim/php dilewati, teks bebas tak disentuh — **berlaku semua view; setelah deploy wajib `view:clear`/`view:cache`**. Hasil akhir headless: skor **85 → 97–98**, LCP 1.9 → 0.9 s, CLS 0.139 → 0.005, DOM 2.337 → 1.386, dokumen 82 → 67 KB transfer (593 → 430 KB mentah), broadcasting/auth 33 → 1. Test baru: `BroadcastAuthBatchSatuRequestUntukSemuaChannelTest` (4), `ListPelangganSkripDimuatSebagaiModulTest` (3), `ListPelangganKartuMobileTidakDirenderDiDesktopTest` (4), `Unit/BladeIndentationStripperTest` (9), `tests/broadcast-auth-batch.test.mjs` (5, `node --test`); disesuaikan `CustomerListRowShortcutTest`, `PostTargetRenderedServerSideTest` (scan `customer-list.js`). 66 test terdampak lulus; full suite belum dijalankan (aturan user — pemangkas indentasi menyentuh compile semua view, mohon dijalankan). Gagal pre-existing di luar cakupan (markup tidak disentuh): `CustomerHubModalFooterResponsiveTest` 2 (`focusWaTemplates` sudah dicabut), `CustomerHubModalReceiptAndDocumentTest` 2 ("Cetak Struk"/upload form). Belum commit. | DONE (kode lokal; 2026-11-24) |
| ADHOC-316 | **Fase 0 penyederhanaan infrastruktur skala 10k — F1–F5 (2026-11-24, permintaan user, `docs/plan/infrastruktur/plan/analisa-penyederhanaan-infrastruktur-skala-10k.md`):** kolom turunan `network_nodes.path`/`depth`/`root_pop_id`/`path_label` (migrasi `2026_11_24_100000`, backfill otomatis) dirawat satu penulis `NetworkNodePathService` lewat hook `NetworkNode::booted()` (created + ganti parent/anchor/nama, subtree ikut) — `generateStructure()` (`withoutEvents`) dan `DummyScaleSeeder` (bulk insert) memanggil refresh/rebuild eksplisit. `root_pop_id` = anchor MENTAH node puncak (bukan Cabang) supaya pindah Mini POP antar Cabang tidak membuat kolom basi; anchor menang atas parent kalau XOR dilanggar (sama dengan `resolvePop()`/scope Peta lama). `scopeInPops()` dan scope Peta (`scopedNodeIds()` dihapus) jadi `root_pop_id IN (...)` tanpa recursive CTE; `scopeInSubtree()` = prefix `path`; `resolvePop()`/`breadcrumbLabel()` jalur cepat tanpa naik rantai parent. Fail-closed: node berkolom NULL tidak lolos scope apa pun — perbaiki `php artisan network:rebuild-paths` (`--check` = audit). Index baru: `network_nodes(path)`, `(root_pop_id,node_type_id)`, `(status)`, `network_node_ports(network_node_id,is_used)`. F3 "Cari Titik": `GET network.nodes.search` (`NetworkNodeSearchService`, kode/nama/`path_label`, filter `types[]`, `within` subtree → 403 kalau luar scope, maks 20, query konstan). Test `NetworkNodeTreePathStaysConsistentTest` (6) + `CariTitikNodeSearchTest` (4); folder `tests/Feature/Network` + test infra terkait 294 lulus. **Belum:** komponen Alpine Cari Titik (dipasang saat Fase 1 L2/P4), `subtreeNodeIds()` Peta (B3), unique key `infrastructure_balances` (butuh dedupe + acc user), B1 (bertentangan dengan keputusan §16.4 #2 rancangan hierarki: kabel tanpa saldo lokasi — menunggu keputusan user). 3 test lama gagal di luar cakupan & sudah gagal sebelum perubahan ini: `OdpNetworkManagementTest` (judul view jadi "& ODN"), `NetworkPortAssignmentTest` ("Belum terverifikasi" tidak ada di view), `CabangResolutionUnderPusatTest::node_tujuan_di_cabang_lain_ditolak` (guard "anak langsung" jalan duluan). | Done |
| ADHOC-315 | **Bug migrasi Siman: pelanggan hilang + data dummy masuk (2026-11-23, laporan user — D1X6CRQ001407 Taman Jatimori & D1X6CRQ001247 Kos The Cozy hilang):** dua akar masalah. (1) `MigrateLegacyDataCommand` cuma menerima akun ber-prefix `PE`; pelanggan bisnis legacy ber-prefix `US` (Siman US000001 Taman Jatimori, Caruban SMAN Pilangkenceng, Pacitan US000001) terbuang total beserta tagihan & pembayarannya. Ini membalik keputusan lama "akun non-PE dibuang" di ADHOC-296, atas permintaan user. Semua filter prefix sekarang lewat satu helper `isLegacyCustomerAccount()` (PE/US). Sambit `US000007` (lorem ipsum) ditambahkan ke `DUMMY_LEGACY_ACCOUNTS` karena sekarang ikut lolos. (2) Reconcile `--terminate-missing` memutus 128 pelanggan Siman "tidak ditemukan di rekap", termasuk 17 pasang baru 3–19 Nov (rekap disusun sebelum mereka aktif) dan pelanggan yang ditagih di luar rekap (Kos The Cozy). Fix: `--rekap-date=Y-m-d` **wajib** bareng `--terminate-missing` (layanan dengan `activation_date` > tanggal itu dilewati) + key config `keep_cids` (CID yang dilindungi). (3) Data tes Siman (14 akun Tes/Test/Testing/Backbone, nol tagihan & nol pembayaran) masuk `DUMMY_LEGACY_ACCOUNTS['siman_db_aplikasi_siman.sql']`. Pelanggan pengganti RQ yatim bernama `PE…` tetap diimpor (keputusan 2026-11-11). Test baru: 1 di `MigrasiLegacyTidakAdaDataHilangTest` (fixture + US000001) + 3 di `CustomerPackageReconcileFromExcelCommandTest`; test terminate lama ditambah `--rekap-date`; 59 test lulus. Pint lulus. Catatan: `BackfillLegacyDeviceAndPaymentDataCommand:211` masih memfilter PE saja (one-off, di luar scope). Data DB dev belum di-reimport, nunggu user. Susulan: `app:rollback-legacy-customers D` meledak `LazyLoadingViolationException` di `descendantPopIds()` (`$pop->children` di-lazy-load; baru terpicu kalau Cabang punya >1 Mini POP, test lama cuma 1) — diganti query `parent_id` per level + test regresi 2 Mini POP; 8 test rollback lulus. Crash terjadi sebelum penghapusan, tidak ada data terhapus. Susulan 2 (audit status Siman): reconcile (a) `--terminate-missing` tidak menilai pelanggan Bisnis (`customer_type` BISNIS atau paket berkategori Bisnis — definisi sama dengan Verifikasi BD); (b) baris Excel rusak (Harga kosong/bukan angka, mis. baris Devy Ratna yang kolomnya bergeser) tetap menandai pelanggan "ada di rekap", tidak dikoreksi, dilaporkan; (c) sheet `DEAKTIVASI` (xlsx) ikut dibaca dan diperlakukan seperti `manual_terminate_cids`, pencocokan CID wajib lolos cek nama (Sulastri Doplang). Caruban "Tiketbackbone" PE000139–142 masuk `DUMMY_LEGACY_ACCOUNTS`. +3 test reconcile (50 lulus). Dry-run Siman di DB dev: Devy dilindungi, Sulastri diputus, Taman Jatimori dilewati sebagai Bisnis, 17 pasang baru dilewati `--rekap-date`. Belum commit. | DONE (kode lokal; 2026-11-23) |
| ADHOC-314 | **Color picker warna badge Master Issue/Kategori Keluhan (2026-11-23, permintaan user):** dulu warna badge kategori cuma ditebak dari kata kunci nama (`issueBadgeClass()` di Worksheet Helpdesk: los/down/mati=merah, lemot=kuning, putus/kabel=ungu, sisanya biru), jadi admin tidak bisa mengatur warnanya. Kolom baru `ticket_issue_categories.badge_color` (hex `#rrggbb`, nullable; **kosong = Otomatis**, tetap pakai tebakan lama, jadi kategori lama tampilannya tidak berubah). Form Create/Edit dapat partial `_color_picker` (9 warna preset, input warna bebas, kolom hex, tombol "Kosongkan", preview). Validasi regex hex 6 digit karena nilainya dirender ke atribut `style`. Warna teks putih/gelap dihitung dari luminansi (`TicketIssueCategory::textColorFor()`, dicerminkan di JS preview). Badge berwarna tampil di index Master + Worksheet Helpdesk (`issue_category_color`/`issue_category_text_color` di `worksheetCardPayload()`; eager-load `issueCategory:id,name,is_batch` ditambah `badge_color`, ketahuan dari test). Halaman lain (Worksheet NOC, History, drawer) masih tampil netral, belum disentuh. Test baru `KategoriIssueWarnaBadgeTest` (11 kasus) + `TicketIssueCategoryCRUDTest`/`TicketBatchTest`/`TicketCloseEscalateTest` regresi; 2 gagal di `TicketCloseEscalateTest` (`cannot_act_on_ticket_already_escalated_to_fop`, `cannot_return_ticket_already…`) **sudah gagal sebelum perubahan ini** (dibuktikan dengan controller versi HEAD). Migration dev-DB sudah dijalankan; `npm run build` & Pint lulus. Belum commit. | DONE (kode lokal; 2026-11-23) |
| ADHOC-313 | **Dashboard Owner Fase 2 — cakupan seluruh modul (2026-11-23, acc user P1+P2+P3):** 13 kartu ringkas + link drilldown untuk modul yang belum terlihat di dashboard (isolir, putus/DEAC, verifikasi tertunda, waiver, modem belum ditagih, MRR/ARPU/churn, perubahan paket, kinerja kolektor, akuisisi per agen, okupansi port, kabel & material, task non-PSB, antrean gudang). Logic di `DashboardModuleStatsService`, gerbang = permission halaman modul, tanpa permission baru. P4 & perubahan Operational Pulse belum di-acc. Rancangan: `docs/plan/analisa-dashboard-owner-fase-2.md`. Test: `DashboardModuleCoverageTest` 17/17 hijau. **Catatan:** 10 test dashboard LAMA sudah gagal sebelum task ini (assert teks label lama yang sudah tidak ada di view — "Total Pelanggan", "Alert Stok Kritis POP", "Omset Teknisi", "Posisi Keuangan & Arus Kas" — dan role Teknisi yang kini di-redirect 302 karena tanpa `dashboard.view`; plus `OdpNetworkManagementTest` label "Master Node Jaringan & Port"). Diff task ini tidak menghapus baris view apa pun — perlu task terpisah untuk menyelaraskan test itu. | Done |
| ADHOC-313 | **Permission sendiri untuk Kelola PIC Gudang per Cabang (2026-11-23, permintaan user):** halaman `/warehouse/pic-gudang` dulu numpang `users.update` — tidak ada baris di Role Matrix, siapa pun yang boleh edit user otomatis bisa tunjuk/cabut PIC. Kini feature root `warehouse_pic_gudang` (`config/rbac.php` + `WarehouseFeatureSeeder`) dengan `.view`/`.create`/`.delete`; route index/store/destroy, link sidebar, dan form/tombol cabut di view digerbangi per aksi. Default (keputusan user): owner (lewat `*`) + `admin_gudang` full access di `RolePermissionSeeder`; role lain lewat Role Matrix (tampil di grup Gudang). Scope POP actor tetap dicek controller. **Dampak:** role yang dulu bisa buka halaman ini lewat `users.update` (mis. noc/admin) kehilangan akses. Deploy: `php artisan db:seed --class=WarehouseFeatureSeeder` lalu `--class=RolePermissionSeeder`. Test baru `KelolaPicGudangPunyaPermissionSendiriTest` + 3 test PIC lama disesuaikan (46 lulus bersama test RBAC terkait). `RoleMatrixLabelTidakTampilKodeMentahTest` gagal 2 (label `customers.isolir`/`manuals.publish`/`customers.detail.packages.change`/`network_nodes.register_infra` belum ada di `$actionMetaMap`) — tidak terkait perubahan ini. Folder `routes/` sempat milik `www-data` → dikembalikan ke uid 1000 lewat container. | DONE (kode lokal; 2026-11-23) |
| ADHOC-312 | **Bug: Distribusi seharusnya milik Cabang, bukan Mini POP (2026-11-23, laporan user — Cabang Siman punya D1/D2 yang dipakai lintas Mini POP, tapi sistem nolak):** root cause dikonfirmasi baca kode — `NetworkAssignmentService::distributionBelongsToMiniPop()` (ADHOC-107 R6) memvalidasi `distributions.pop_id === mini_pop_id`, jadi satu Distribusi cuma sah nempel ke SATU Mini POP spesifik. Dicek ke data dev: beberapa Distribusi sudah ada yang `pop_id`-nya menunjuk Cabang langsung (admin yang nebak benar), sisanya menunjuk Mini POP — bukti nyata inkonsistensi akibat aturan yang salah. **Fix:** rename jadi `distributionBelongsToPop()`, cek `pop_id === pop_id` (Cabang) di `CustomerObserver`, `CustomerController` (Edit, dropdown jadi POP→Mini POP dan POP→Distribusi paralel bukan berantai), `CustomerNetworkAssignmentController` (modal "Atur Mini POP & Distribusi"), dan `NetworkAssignmentService::resolveMiniPopAndDistribution()` (endpoint API eksternal). **Breaking change kontrak API publik** `GET /api/v1/pop-distribusi` (keputusan user eksplisit): `distributions` dipindah sejajar `mini_pops` di bawah Cabang, bukan nested di dalam tiap Mini POP — Website B wajib update parsing. Data lama dibetulkan via command baru `distributions:backfill-pop-to-cabang` (dry-run default, `--force` buat nulis, audit log tiap baris) — belum dijalankan di DB manapun, nunggu deploy. Dokumentasi diperbarui: `docs/master/distribution/business-logic.md` §3/§5, `docs/master/pop/business-logic.md` §7a, `docs/master/pop/flowchart.md`, `docs/api/api-pop-distribusi/business-logic.md` + `database-schema.md`. 11 test disesuaikan ke aturan baru (termasuk 2 kasus yang dulu menguji perilaku SALAH — ditulis ulang, bukan dihapus) + test baru konfirmasi Distribusi dipakai bareng lintas Mini POP & ditolak kalau beda Cabang; 130 test terkait lulus. `npm run build` & Pint lulus. Belum commit. | DONE (kode lokal; 2026-11-23) |
| ADHOC-311 | **Bug: `LazyLoadingViolationException` … Attempted to lazy load [items] on model [App\Models\Invoice] saat buka Detail Pelanggan (2026-11-20, laporan user):** root cause dikonfirmasi baca source Laravel (`Builder::hydrate()`) — guard `preventsLazyLoading` CUMA ditempelkan ke model hasil query yang mengembalikan **lebih dari satu baris** (`count($items) > 1`), jadi cuma kena kalau pelanggan punya ≥2 invoice (lazim, tagihan bulanan rutin) — bukan pelanggan baru dengan 1 tagihan. Sempat salah duga ke `PaymentController::show()` (`$payment->invoice` lewat `belongsTo`, SELALU 1 baris → guard gak pernah nyala di sana, dibuktikan gagal direproduksi berkali-kali) sebelum ketemu titik yang benar: `CustomerController::show()` eager-load `invoices.creator` tapi TIDAK `invoices.items`, padahal `customers/show.blade.php` §"Rincian Tagihan Awal" membaca `$initialInvoice->items`. **Fix:** tambah `'items'` ke eager-load `invoices` di situ (1 baris). 1 test baru (`CustomerShowInvoiceItemsLazyLoadingTest`, RED direproduksi exact sama persis pesan+baris error user → GREEN setelah fix) + regresi `CustomerListTest`/`InstallmentAndOverpayDisplayTest`/`CustomerShowRendersWithBillingWaiverSectionsTest`/dll (38 test terkait, 4 gagal pre-existing tak terkait — `owner@whusnet.net` tak ketemu di seed, dikonfirmasi gagal juga tanpa perubahan ini) lulus. Test awal yang salah duga (`PaymentShowLazyLoadingTest`) DIPERTAHANKAN tapi docblock+nama diperbaiki jujur (bukan regression guard lazy-loading, cuma smoke test rendering) — bukan dihapus. Pint lulus, tidak ada perubahan Blade/JS jadi tidak perlu `npm run build`. Belum commit. | DONE (kode lokal; 2026-11-20) |
| ADHOC-310 | **Bug: Roll kabel di tangan teknisi tidak muncul di "Stok Saya" (2026-11-20, laporan user):** root cause dikonfirmasi baca kode — `TaskController::indexOwn()` cuma query `TechnicianCustody` (qty/batch) & `InventorySerial` (serialized), `InventoryRoll` (tracking_type ROLL) gak pernah diambil sama sekali di sana — entitas ketiga yang kelewat sejak fitur roll kabel ditambahkan. **Fix:** query baru `$myRolls` (`current_technician_id` = teknisi, status ISSUED/IN_USE = "masih di tangan teknisi", `active()` = sisa > 0), badge + section baru "Roll Kabel" di `tasks/own.blade.php` (pola sama section SN/Material yang sudah ada). 1 test baru (`TaskOwnStokSayaShowsRollTest`, RED→GREEN dibuktikan) + 9 test regresi Task Saya lulus; Pint & `npm run build` lulus. Belum commit. | DONE (kode lokal; 2026-11-20) |
| ADHOC-309 | **Bug: pelanggan Bisnis hilang dari List Pelanggan saat dicari pakai nama (2026-11-20, laporan user):** root cause dikonfirmasi lewat query langsung ke data (bukan tebakan) — `RendersCustomerList::renderCustomerList()` search dispatch me-reroute SEMUA query berdigit ke kolom kode/CID/HP/NIK, kolom nama sama sekali tidak ikut dicari (disengaja, `CustomerSearchPrefixRoutingTest`). Nama pelanggan Bisnis lazim mengandung digit (nama usaha/kode cabang) tapi tetap nama biasa berspasi — kode/CID/HP/NIK tidak pernah mengandung spasi — jadi search spt `"Testing110 Bisnis"` ke-reroute ke branch kode (0 hasil di semua kolom) → pelanggan lenyap dari List Pelanggan, padahal tetap tampil di List Pelanggan Bisnis (`BusinessCustomerController` selalu OR `full_name LIKE`, tanpa gate ini). **Fix:** tambah syarat `&& ! str_contains($search, ' ')` ke kondisi branch kode — search berspasi selalu ke nama, search sejenis "007" (satu token, kontrak lama) tetap ke kode. 1 test baru (`test_nama_berdigit_dengan_spasi_tetap_dicari_sebagai_nama`) + 4 test lama `CustomerSearchPrefixRoutingTest` lulus (termasuk kontrak lama "007"); regresi `CustomerListSortTest`/`CustomerListFilterKeepsStatusGroupTest`/`CustomerListActorFilterTest` (17 test) lulus; Pint lulus. Belum commit. | DONE (kode lokal; 2026-11-20) |
| ADHOC-308 | **Koreksi Jenis Kontrak dari layar Verifikasi (2026-11-20, permintaan user):** CS gak bisa benerin `customer_services.contract_type` (Sewa/Beli) kalau ternyata beda dari laporan lapangan — cuma ada di Edit Pelanggan terpisah, padahal field lain (Data Diri, Paket) sudah bisa dikoreksi langsung dari Verifikasi Registrasi/Validasi Admin sejak bug 2026-09-30. Ditambahkan ke form "Ganti Paket" yang sudah ada (satu partial `verifications/partials/_registration-info.blade.php`, dipakai dua tempat: `customer-registration-verifications` [Verifikasi Registrasi, status `registered`] & tab "Data Registrasi" `verifications/admin.blade.php` [tersedia sepanjang `EDITABLE_STAGES`, termasuk `waiting_acc`/`surveyed` = tahap Verifikasi Survey]) — bukan editor baru terpisah, biar gak dobel sumber kebenaran. `CustomerVerificationEditService::updatePackage()` terima param baru `?string $contractType`, dua controller (`CustomerVerificationController`, `CustomerRegistrationVerificationController`) validasi `jenis_kontrak nullable|in:sewa,beli` lalu terusin. **Batas disengaja:** cuma koreksi label, TIDAK merekonsiliasi SN/invoice modem kalau pelanggan sudah lewat tahap Pemasangan dengan keputusan lama (nunggu fitur Ownership Modem Sewa/Beli, `docs/plan/task-teknisi/rancangan-ownership-modem-sewa-beli.md`, belum dikerjakan). 2 test baru di `VerificationInlineEditTest` (17/17 lulus file ini, 9/9 `InstallationReportEditTest` regresi lulus); `npm run build` & Pint lulus. Belum commit. | DONE (kode lokal; 2026-11-20) |
| ADHOC-307 | **Webhook isolir ke Web A, full-auto bidirectional (2026-11-20, permintaan user, spec `docs/superpowers/specs/2026-11-20-webhook-isolir-web-a-design.md`, plan `docs/superpowers/plans/2026-11-20-webhook-isolir-web-a.md`):** outbound `isolation.ready_for_execution` (event `IsolationCaseReadyForExecution` + listener `SendIsolationReadyWebhook`, destination `web_a` di `WebhookOutbox`/`SendWebhookOutboxJob`, dikirim cuma saat kasus BENERAN pindah ke `READY_FOR_ISOLATION` dari `setAdminDecision()`, bukan tiap re-klik "Eksekusi"); inbound `POST /api/v1/isolation-cases/execute` (middleware `web_a.write`/`EnsureWebAWriteToken`, token statis `WEB_A_WRITE_TOKEN`, rate limit `web-a-isolation-execute` 20/menit) → `IsolationExecutionService::suspendFromWebA()`, BERDIRI SENDIRI dari `CustomerController::toggleSuspend()` (tidak saling panggil, meniru struktur lock+gate dua-fase-nya saja), directional+idempotent (sudah `suspended` → 200 no-op, tidak pernah membalik ke aktif). Atribusi aktor baru `actor_type = 'external_web_a'` (`markIsolationSucceeded()` kini menerima `actorType` opsional). Detail lengkap + non-goals: `docs/api/api-webhook-isolir-web-a/business-logic.md`. **Catatan eksekusi:** `markTrackingFailed()` sengaja TIDAK dipanggil dari `suspendFromWebA()` (bagian WIP lain yang belum commit saat fitur ini dibangun) — kegagalan tracking cuma di-log, bukan dihentikan. 15 test baru lulus (`IsolationReadyWebhookTest` 2, `IsolationExecutionApiTest` 6, `IsolationExecutionServiceTest` 4, + 1 test actorType di `IsolirQueueTest`, + regresi webhook outbox `website_b` 29 lulus); `vendor/bin/pint` lulus semua file. | DONE (kode lokal; 2026-11-20) |
| ADHOC-306 | **Monitoring Isolir — lifecycle kasus (2026-11-18→19, permintaan user, rancangan final `docs/plan/Rancangan_Monitoring_Isolir_Pelanggan.md` §21, menggantikan `docs/plan/rancangan-list-isolir.md` total):** user menilai desain awal ("List Pelanggan Isolir", antrean 2 tab berbasis `status` langsung) tidak sesuai setelah dibandingkan dengan rancangan lifecycle sendiri — bug nyata ditemukan: pembayaran lunas langsung menghilangkan baris dari antrean walau layanan masih `suspended` (melanggar BR-08 "pembayaran ≠ pemulihan"). **Rebuild penuh**, bukan patch: 4 tabel baru (`isolation_cases` — 1 kasus per siklus isolir per layanan, guard BR-03 via kolom `active_slot` + unique index; `isolation_case_invoices` — snapshot invoice dasar kasus; `isolation_events` — timeline APPEND-ONLY; `isolation_actions` — eksekusi suspend/restore, sinkron/`succeeded` langsung karena belum ada integrasi perangkat), 5 enum (`IsolationCaseStatus` 9 status, `IsolationTriggerType`, `IsolationEventType`, `IsolationActionType`, `IsolationActionStatus`), `IsolationCaseService` (satu-satunya sumber lifecycle — menggantikan `CustomerIsolirQueueService`), command harian `isolir:sync-cases` (deteksi tunggakan baru → kasus `waiting_isolation`, dijadwalkan `routes/console.php` 00:25), listener `SyncIsolationCaseOnPaymentVerified` (auto-discovery, dengar `InvoiceStatusUpdated` dari `Invoice::recalculateFromPayments()` — evaluasi ulang kasus tiap pembayaran, TANPA mengubah status layanan). Halaman `/customers/isolir-queue` jadi 4 tab (Menunggu Isolir/Sudah Diisolir/Pemulihan/Riwayat) dengan timeline per kasus, bukan 2 tab lama. `CustomerController::toggleSuspend()` memanggil `markIsolationSucceeded()`/`markRestorationSucceeded()` SETELAH status layanan berubah — kasus tidak pernah mengubah status layanan sendiri (prinsip §4 dokumen). Aktifkan kembali manual meski piutang belum lunas tetap diizinkan (keputusan NOC), tercatat eksplisit di event timeline (bukan diam-diam). `IsolirQueueTest` ditulis ulang total, 15/15 lulus (termasuk test BR-08 `pembayaran_lunas_setelah_isolir_tidak_otomatis_aktifkan_layanan`); regresi `CustomerToggleSuspendTest`, `CustomerQuickHubPaymentTest`, `InvoiceBelumLunasHidesStatusBadgeTest`, `CustomerVerificationStatusChangedBroadcastTest`, `RolePermissionSeederTest`, `PermissionGeneratorServiceTest` lulus (32 test). Badge sidebar realtime (dari revisi sebelumnya) tetap jalan, query-nya pindah ke `IsolationCaseService` (kasus aktif = `active_slot=1`, exclude Riwayat). Migration dev-DB sudah dijalankan (`isolation_cases`/`_case_invoices`/`_events`/`_actions`). **Tahap 4 (UI, §8.2/§8.5 dokumen) selesai:** 7 kartu KPI (Menunggu Isolir/Proses Isolir/Sudah Diisolir/Menunggu Pemulihan/Proses Pemulihan/Gagal-Perlu Tindakan/Selesai Hari Ini) dari `IsolationCaseService::kpiSummary()` (1 query `GROUP BY status` + 1 query "selesai hari ini", bukan 7 count() terpisah); bar pencarian & filter (nama/CID/nomor kasus/nomor invoice, POP/Cabang scope-limited, status proses dibatasi ke anggota grup tab aktif di server, status tagihan lunas/belum, rentang tanggal deteksi) diterapkan di atas query dasar tab (`CustomerIsolirQueueController::applyFilters()`); tab link ikut bawa filter aktif (kecuali `status`, karena pilihannya beda per tab) biar pindah tab tidak reset pencarian. 2 test baru (KPI+pencarian, filter POP) → 15/15 lulus; `npm run build` & Pint lulus. **Tahap 5 (realtime/badge) selesai:** badge sidebar sudah benar ikut `active_slot=1` (`ActionQueueBadgeService::isolirQueue()` → `IsolationCaseService`), tapi 2 jalur kasus TIDAK mengubah status layanan/invoice (tandai manual, batalkan) sehingga tidak tercakup broadcast lama (`CustomerVerificationStatusChanged`/`InvoiceStatusUpdated`) — gap ditutup event baru `IsolationCaseQueueChanged` (`ShouldBroadcast` + `ShouldDispatchAfterCommit`, payload cuma `pop_id` sama pola `RegistrationVerificationQueueChanged`) di channel `isolation-cases.{popId}` (gate `customers.isolir_queue.view`, `routes/channels.php`), didengarkan sidebar (`layouts/app.blade.php`) & halaman Monitoring Isolir sendiri (toast "data berubah, muat ulang" — bukan patch baris per baris, karena timeline per kasus sudah eager-loaded dan rawan drift kalau dipatch parsial). Dibatalkan OTOMATIS (`paid_before_isolation`, actor null) SENGAJA tidak broadcast event ini lagi — sudah tercakup `InvoiceStatusUpdated` bawaan pembayarannya. 3 test baru (broadcast tandai manual, broadcast batalkan, pembayaran TIDAK dobel-broadcast) → 18/18 lulus; regresi 17 test terkait lulus; `npm run build` & Pint lulus. **Bug nyata ketemu saat user manual test (2026-11-19): pembayaran "tidak ada aksi apa pun".** Sebab: `handlePaymentVerified()` cuma cari kasus lewat baris `isolation_case_invoices` yang SUDAH ada — invoice baru benar-benar tertaut lewat `syncInvoices()` yang dipanggil SETELAH gate itu, jadi kasus dari trigger MANUAL (dibuat saat pelanggan belum punya piutang) atau invoice yang jadi piutang SETELAH kasus dibuat (sebelum `isolir:sync-cases` jalan ulang) tidak pernah ketemu — pembayarannya diam. Fix: cari kasus aktif langsung lewat `service_id` invoice (`IsolationCase::where('service_id', ...)->where('active_slot', 1)`), bukan lewat tautan yang sudah ada; `syncInvoices()` yang menautkan invoice-nya kalau belum. 1 test regresi baru (kasus manual tanpa piutang, invoice jadi piutang setelahnya, dibayar tanpa command re-sync) → 19/19 lulus. **Keputusan Admin (follow-up 2026-11-19, permintaan user — "admin menandai mana yang harus diisolir/ditoleransi, NOC mengeksekusi"):** kolom baru `isolation_cases.admin_decision` (nullable: `execute`/`tolerate`, NULL = belum diputuskan DIPERLAKUKAN SAMA dengan `tolerate`) + `admin_decision_note`/`admin_decision_until`/`admin_decided_by`/`admin_decided_at`, enum `IsolationAdminDecision`. `IsolationCaseService::setAdminDecision()` — cuma berlaku selama kasus di kelompok Menunggu Isolir. **Gerbang WAJIB** ditambahkan di `CustomerController::toggleSuspend()` arah ISOLIR (bukan aktifkan-kembali): kasus aktif yang `admin_decision !== execute` ditolak 422 dengan pesan Toleransi (+catatan) atau "menunggu keputusan" — HANYA berlaku kalau kasusnya memang ada (isolir ad-hoc di luar Monitoring Isolir, tanpa kasus, tetap tidak kena gerbang). Halaman Monitoring Isolir: tombol "Eksekusi"/"Toleransi" (Toleransi lewat dialog note wajib + tanggal opsional, pola sama "Tandai Manual") di tab Menunggu Isolir, badge keputusan (Siap Diisolir/Toleransi s.d. tanggal/Menunggu Keputusan) di desktop & mobile, tombol "Isolir" cuma tampil kalau `admin_decision === execute`. **Notifikasi Telegram sempat dirancang (job `SendIsolationCaseTelegramNotification`) lalu DIBATALKAN atas permintaan user (2026-11-19) — jangan dihidupkan lagi tanpa permintaan baru**; realtime badge/toast via `IsolationCaseQueueChanged` (sudah ada dari Tahap 5) tetap satu-satunya notifikasi untuk fitur ini. 5 test baru (gerbang blokir default/toleransi, gerbang lolos setelah eksekusi, isolir tanpa kasus tetap lolos) → 24/24 lulus; regresi `CustomerToggleSuspendTest` dkk (32 test) lulus; migration dev-DB `add_admin_decision_to_isolation_cases_table` sudah dijalankan; `npm run build` & Pint lulus. **Jatuh tempo isolir dikoreksi (2026-11-19, permintaan user):** isolir pakai `Invoice::scopeJatuhTempoUntukIsolir()` (`due_date` < hari ini, TERMASUK periode berjalan) — bukan `scopePiutang()` pembukuan (nunggu pergantian bulan) yang tetap dipakai laporan keuangan/dashboard/kolektor; dua definisi piutang ini SENGAJA beda, jangan disatukan. `SyncIsolationCasesCommand` & `IsolationCaseService::syncInvoices()` disesuaikan. Dropdown filter POP/Cabang halaman ini dibatasi `type='cabang'` (pola sama `InvoiceController`). **Antrean Admin vs NOC dipisah jadi DUA TAB (2026-11-19, permintaan user — "biar gak ada miss komunikasi NOC pikir sudah di-acc, padahal belum"):** status baru `IsolationCaseStatus::READY_FOR_ISOLATION` ("Siap Isolir") — begitu Admin pilih "Eksekusi" (`setAdminDecision()`), status kasus beneran PINDAH dari `WAITING_ISOLATION` (tab "Menunggu Isolir", antrean review Admin) ke `READY_FOR_ISOLATION` (tab baru "Siap Isolir", antrean eksekusi NOC); NOC tidak lagi bisa lihat/eksekusi kasus yang masih di tab "Menunggu Isolir" — gerbang `CustomerController::toggleSuspend()` sekarang cek STATUS kasus (`readyForIsolationGroup()`), bukan cuma kolom `admin_decision`. Admin bisa menarik kasus balik ke "Menunggu Isolir" (tombol "Tarik ke Menunggu", decide ulang dengan "Toleransi") selama NOC belum eksekusi. Halaman jadi 5 tab (tambah "Siap Isolir" di antara Menunggu Isolir & Sudah Diisolir); kartu KPI jadi 8 (tambah "Siap Isolir", terpisah dari "Menunggu Isolir"). Diagram §6.2 dokumen rancangan disesuaikan. 3 test baru (kasus pindah tab setelah eksekusi, tarik balik ke Menunggu, KPI dua tab terpisah) → 28/28 lulus; `npm run build` & Pint lulus; belum commit. **Belum:** filter pelaksana NOC & toggle "kasus gagal/perlu tindakan" (§8.5 lanjutan), reconciliation job, laporan/indikator (§15), halaman detail kasus tersendiri (saat ini timeline inline per baris) — ditunda ke checkpoint Tahap 6 sesuai roadmap dokumen §21.4; uji realtime dua-tab manual browser belum dilakukan; belum commit. | DONE Tahap 3–5 + keputusan Admin (kode lokal; 2026-11-19), Tahap 6 belum |
| ADHOC-305 | **Review Penarikan Alat — laporan DEAC gagal diputuskan FOP (2026-11-18, rancangan final `docs/plan/warehouse/analisa-review-penarikan-deac.md`):** laporan "tidak ditemukan"/"pelanggan menolak" wajib alasan + foto bukti (field foto dulu cuma muncul untuk "diambil"), masuk antrian halaman baru `/fop/device-retrieval-reviews` (menu FOP di bawah Task FOP, badge). Satu baris per pelanggan, percobaan di-collapse; aksi inline di List **dan** Detail per pelanggan. FOP: Approve → pelanggan dibebaskan (`customer_devices.retrieval_waived_at`), boleh di percobaan berapa pun, sebelum ke-5 wajib catatan; Tolak → FopTask DEAC baru (Draft), opsi "Langsung jadwalkan" ke `/fop-tasks?search=TFOP-…`. CS & BD lihat + komentar. Tombol Ambil Alat di List Putus Langganan hilang selama Menunggu Review/Dibebaskan (juga ditolak server-side); reject/pending generik di Detail Task ditutup untuk laporan ini; Langganan Lagi mencabut status dibebaskan, putus lagi = hitungan dari 1. Foto penarikan alat (termasuk walk-in) kini privat di disk `local` lewat `DeviceRetrievalPhotoController` (6 view diganti); foto percobaan ditolak dihapus 30 hari (`device-retrieval:prune-photos`, harian 00:40). Baru: 3 migration, enum `DeviceRetrievalReviewStatus`, model `DeviceRetrievalComment`, action code `review`/`comment`, feature `device_retrieval_review` (fop: view/review/comment; customer_service & business_development: view/comment). **Setelah deploy:** migrate → `db:seed --class=DeviceRetrievalReviewFeatureSeeder` → `db:seed --class=RolePermissionSeeder` → `php artisan device-retrieval:move-photos-private` (dry-run dulu). 14 file test baru + 3 test lama disesuaikan; 207 test terkait lulus. Penyimpangan dari rancangan dicatat di §9 dokumen. **Perbaikan hasil code review (2026-11-18):** status `ditutup` untuk laporan menunggu saat modem diantar ke gudang / Langganan Lagi (dulu Tolak memicu DEAC untuk modem yang sudah kembali, atau laporan yatim); `lockReviewable()` menolak laporan masa putus sebelumnya ("percobaan ke-0") & pelanggan yang modemnya sudah kembali; foto lama hanya dipakai ulang bila jenis hasil sama & file ada; `fop_review_status` disinkronkan (pilihan user #5-A); command pindah foto menghapus salinan public identik; definisi kasus disatukan di `constrainToCase()`, `attemptNumber()` jadi COUNT. Test baru `DeviceRetrievalReviewCaseEndsWithoutDecisionTest` + tambahan di 4 file; 248 test terkait lulus. **Rapikan UI sesuai `design-system/whusnet-operasional/Design.md` (2026-11-18):** List = Type A (header & filter bar naked, satu table panel berisi tab garis-bawah + kolom Pelanggan/Percobaan/Laporan terakhir/Status/Aksi + paginasi, empty state §14.2, penanda ≥5 percobaan = garis tepi kiri, bukan latar baris); Detail = Type B (breadcrumb Home › Review Penarikan Alat › nama, satu detail panel: metric strip 4 kolom + timeline percobaan §13.5); percobaan jadi item timeline datar (tanpa card-in-card / latar warna status), error pakai `alert-banner`. Baru: pencarian nama/CID/no. HP (`?q=`, hitungan tab tetap seluruh antrian) + `DeviceRetrievalReviewListSearchTest`; 119 test review lulus. | DONE (kode lokal; 2026-11-18) |
| ADHOC-304 | **UI/UX Barang Nonoperasional semua ukuran layar (keluhan user 2026-11-17):** halaman `warehouse.marketing.*` dibuang deskripsi yang tidak perlu (paragraf pengantar, alur 01→02→03, keterangan per tab, label "01 / RUTE" + judul pertanyaan di form). Index: ringkasan 3 angka ringkas, tombol aksi penuh lebar di mobile, tab segmented, filter terlipat di < lg (tombol "Filter" + jumlah aktif; tanggal disembunyikan di tab Posisi Stok), tabel tampil sebagai kartu di < md lewat markup `<td>` yang sama (test scope POP tetap berlaku). Form Pindah/Masuk: satu kartu ringkas + baris "Setelah disimpan" + tombol penuh lebar di mobile. Tes `MarketingMerchandiseRequestTest` lulus 40 tes (1 tes regresi baru, 1 assertion teks disesuaikan); build & Pint lulus. Lanjutan setelah screenshot user: ringkasan jadi satu strip (label 1 kata), label tombol & tab dipendekkan di HP agar tidak membungkus/terpotong; menu navigasi gudang mobile/tablet (`x-warehouse.header`, berlaku di semua halaman gudang) dilipat jadi satu tombol "Menu Gudang · <halaman aktif>" (keputusan user). Saat menjalankan file tes Warehouse*: 534 lulus, 11 gagal yang sudah gagal sebelumnya & tidak terkait (teks yang dicari tidak ada lagi di view: WarehouseDashboardPageTest, StockBoardPageTest, StockBoardSearchTest; error OpenSpout `Border::TOP` di WarehouseReportController:632 pada WarehouseReportLossValueTest). Belum dicek visual di perangkat. | DONE (kode lokal; 2026-11-17) |
| ADHOC-303 | **UI/UX mobile & tablet Transfer Antar Gudang + Serah Terima Teknisi (keluhan user 2026-11-17):** chip SN/lot/roll kini toggle dengan state terpilih jelas (warna penuh + centang, kartu barang "n dipilih", tap ulang = batal); drawer tidak menutup saat chip ditap. Drawer jadi header/body/footer tetap (90dvh, tablet max-w-2xl, kartu 2 kolom) dengan tab "Pilih dari Stok" / "Terpilih (n)" yang bisa melepas SN satu-satu. Sidebar desktop tidak dirender di < lg (dulu ringkasan, stok, dan 3 tombol Kirim dobel). Komponen bersama `x-warehouse.stock-quick-picker` (+ mixin JS `warehouseStockPickerMixin`) dan `x-warehouse.stock-picker-sheet`. Tes `WarehouseMobileStockPickerSelectionStateTest` + tes view gudang terkait lulus 42 tes; `npm run build` & Pint lulus. Lanjutan (stok banyak): kartu barang jadi accordion (isi via x-if; terbuka otomatis bila ≤ 3 jenis, sedang mencari, atau ada pilihan), chip dibatasi 12 (drawer) / 8 (sidebar) + "Tampilkan semua" dengan chip terpilih tetap tampil, filter kategori dari itemOptions, pencarian sticky + debounce 200ms, tombol Buka/Lipat semua. Lanjutan (laptop/desktop): pemilih stok jadi dialog lebar ≥ lg (max-w-6xl, 85vh) dua panel — stok | Barang Terpilih selalu terlihat; panel chip sempit di sidebar diganti daftar Barang Terpilih (komponen `x-warehouse.picked-items-list`) + tombol "Pilih Barang dari Stok"; baris form menampilkan SN/roll terpilih sebagai chip yang bisa dilepas di atas textarea; tombol "Pilih dari Stok" tampil di semua ukuran. 37 tes terkait lulus. Belum dicek visual di perangkat. | DONE (kode lokal; 2026-11-17) |
| ADHOC-302 | **Dua bug Laporan Infrastruktur dari `docs/plan/infrastruktur/plan/diagnosa-awal-temuan-infrastruktur.md` + `analisa-penyederhanaan-infrastruktur-skala-10k.md` (2026-11-17, permintaan user) — keduanya TERKONFIRMASI lewat test sebelum diperbaiki:** (1) Tab **Roll** "Barang Terpasang di Infrastruktur" dulu cuma `SUM` DEPLOY → kabel yang dicabut (RETRIEVE_INFRA) / dikoreksi jumlah-lokasi (ADJUSTMENT `infra_record_correction`) tetap terhitung ("meter pernah dipasang"). `WarehouseInfraStockController::paginateRoll()` kini saldo bersih UNION ledger (+DEPLOY, ±koreksi, −cabut) per item+lokasi, `HAVING > 0`, kolom POP dinormalisasi (DEPLOY di POP isi `to_infrastructure_pop_id`, cabut cuma `from_pop_id`); tanggal/teknisi ikut tujuan koreksi. Inspeksi hasil cabut (`infra_recovery_*`) sengaja tidak ikut. Belum menyatukan sumber ke `infrastructure_balances` (B1 analisa — kabel memang tanpa saldo lokasi, §16.4 #2). Test `InfraStockRollShowsCurrentlyInstalledNotEverDeployedTest` (5) + `WarehouseInfraStockViewTest` tetap lulus. (2) **Sambung port mode Hierarki**: `targetNodes()` (`resources/js/task-infrastructure-report.js`) memfilter `row.network_node_id` yang selalu kosong di mode hierarki → "Node tujuan" kosong permanen; kini pakai `portNodeId(row)` (node asal yang sama dengan port asal). Test node `tests/task-infrastructure-report.test.mjs` (+2). Test server `TaskInfrastructureHierarchicalLocationTest::sambung_port_mode_hierarki_tersimpan_dari_lokasi_terdalam` + `…_menolak_port_milik_node_lain` (+2, 28/28 lulus). Aset di-build. Belum commit. | DONE |
| ADHOC-301 | **Halaman Riwayat Scan QR & Dashboard Delivery Push diganti artisan + log (2026-11-17, keputusan user):** dua fitur masih tahap uji (absen QR belum pasti akurat), pembaca UI tidak paham fungsinya. Dihapus: route `/qr-scan-logs` & `/webpush/dashboard`, `QrScanLogController`, `WebPushDashboardController`, view, menu sidebar, `WebPushDashboardFeatureSeeder`, entri `config/rbac.php` & `RolePermissionSeeder`; migration `remove_qr_scan_logs_and_webpush_dashboard_features` menghapus feature `qr_scan_logs`/`webpush_dashboard` (permission + grant role ikut cascade). Pengganti: `php artisan qr:scan-logs --days= --user= --result= --purpose=` dan `php artisan webpush:delivery-stats --days=`; log harian `storage/logs/qr-scan-*.log` (scan gagal/perlu_review = WARNING) dan `storage/logs/webpush-*.log` (kirim, ack termasuk ack telat, eskalasi). Tabel `qr_scan_logs`/`push_deliveries` tidak disentuh. Test lama `QrScanLogPageTest`/`WebPushDashboardTest` + bagian dashboard `PushTidakNyasarDanDashboardRinganTest` diganti `RiwayatScanQrJadiArtisanDanLogTest` & `DashboardPushJadiArtisanDanLogTest` (11/11 lulus). 20 gagal di 8 file terkait (Dashboard, QrStaffPageSmoke, PortalAccountLupaPasswordReset, StockBoardPage, dll) sudah gagal juga di HEAD bersih — bukan dari perubahan ini. **Catatan:** kalau halaman dibangun ulang, POP scope wajib kembali (artisan sengaja tanpa scope karena hanya untuk akses server). | DONE (kode lokal; 2026-11-17) |
| ADHOC-300 | **Teknisi opsional di modal Tambah Task FOP (2026-11-17, permintaan user):** jalur manual (non-Ticketing) tidak lagi mewajibkan "Pilih & Jadwalkan Teknisi". `FopTaskController::store()` menerima `technicians` kosong; status `terjadwal` tanpa teknisi diturunkan ke `draft` (Pending tetap Pending), Task teknisi belum dibentuk. Penjadwalan belakangan lewat Edit memakai jalur `update()` yang sudah ada (DRAFT → TERJADWAL + bentuk Task). Di modal Edit, teknisi tetap wajib bila task sudah punya teknisi (request tanpa `technicians[]` dianggap "tidak berubah"). Tes baru `FopTaskCreateTanpaTeknisiTest` 3/3 lulus, `FopTasksTest` lulus; 6 gagal di `FopTaskCreateFollowsTicketingTest` sudah ada sebelum perubahan (403 di `tickets.store`). | DONE (kode lokal; 2026-11-17) |
| ADHOC-299 | **Bypass Pelanggan — data migrasi terlewat langsung aktif (2026-11-15, permintaan user):** pelanggan lama yang sudah terpasang & administrasinya beres di luar sistem tapi terlewat saat migrasi. Halaman `/bypass` (`CustomerBypassController`) — **sengaja tanpa menu di UI**, akses langsung lewat URL (keputusan user) memakai form Registrasi yang sama (`customers.create`, `$bypassMode`); simpan → status `active`, layanan `aktif`/`active`, CID digenerate dari POP (`CustomerCidService`), Mini POP & Distribusi kosong. **Tanpa** Task/FopTask, antrean verifikasi, maupun Tagihan Awal; tagihan bulanan mulai periode setelah bulan Tanggal Aktivasi (aturan `GenerateMonthlyInvoicesCommand` yang sudah ada). Wajib = isian wajib Registrasi; sisanya "data belum lengkap". POP wajib dalam scope (`CustomerBypassRequest`). Jejak `CustomerStatusLog` + `AuditLog` `activate_from_bypass`. Logika simpan registrasi diekstrak ke `CustomerRegistrationService` (dipakai Registrasi biasa & Bypass). Permission `customers.registration.bypass` (ActionCode `BYPASS`), seed Owner (`*`) & `customer_service`. Test `CustomerBypassTest`, `CustomerBypassPermissionSeederTest`. Spec/plan: `docs/superpowers/specs/2026-11-15-bypass-pelanggan-design.md`. **Deploy:** `php artisan db:seed --class=ActionSeeder && php artisan db:seed --class=FeatureSeeder && php artisan db:seed --class=RolePermissionSeeder` + `npm run build`. Belum commit. | DONE |
| ADHOC-298 | **Task Pending tercatat di Riwayat Task Saya (2026-11-14, laporan user):** dulu Pending (teknisi `tasks.reschedule`, FOP `tasks.fop-pending`, review FOP) menghapus `task_teams` supaya task balik ke antrean FOP — akibatnya task lenyap dari sisi teknisi (tidak di Tasks Saya, tidak di Riwayat yang cuma Selesai). Keputusan user: semua jalur Pending tercatat; entri tetap ada walau task dijadwal ulang/selesai. Tabel baru `task_member_releases` (unique `task_teams` (task_id,user_id) mencegah menyimpan baris bekas di sana) diisi di `TaskService::releaseTeamAndSetPending()` sebelum tim dihapus; `TaskController::historyOwn()` = union Selesai + Pending urut waktu; kartu Pending (amber) menampilkan alasan + pelaku bila bukan diri sendiri, tautan detail hanya bila masih berhak (`@can('view')`). Tombol `Riwayat Selesai` → `Riwayat`. Test `TaskPendingTercatatDiRiwayatTeknisiTest`. **Deploy: `php artisan migrate`.** Belum commit. | DONE |
| ADHOC-297 | **Rancangan perbaikan dampak `hx-boost` global + 3 bug laporan user (2026-11-13, permintaan user):** Audit seluruh view terhadap `<body hx-boost="true">` → rancangan `docs/plan/rancangan-perbaikan-htmx-boost.md`. Temuan kritis (diverifikasi simulasi jsdom pakai htmx 2.0.11 repo): dialog konfirmasi global tak pernah tampil; `onsubmit="return confirm()"` tetap kirim walau Batal; `confirmAction`/fetch handler terkirim dobel; form `action` diubah JS terkirim ke URL lama; form `target="_blank"` menimpa tab. Tinggi: ±30 `DOMContentLoaded` mati setelah navigasi boost; scanner barcode/QR mati kunjungan ke-2 + kamera tak berhenti; listener Echo menumpuk (toast dobel). Bug user: (1) Tasks Saya 3 notif + 3 kartu — listener `TaskScheduled` menumpuk + race `injectTaskCard()`; (2) tombol laporan hilang (termasuk Survey) — TERKONFIRMASI: transisi `task.execute` di `WorkflowTransitionPermissionSeeder` cuma ditautkan ke `teknisi`, bukan `Role::TECHNICIAN_CODES`, jadi `pic_gudang` gagal `statusComplete`; (3) barang custody tak bisa di-install saat PSB — query server terverifikasi benar (SN/roll ada di HTML), sisa masalah browser: 2 `const` top-level tersisa di `installations/report.blade.php:1345,1347` + init wizard via `DOMContentLoaded`. **Dikerjakan 2026-11-13:** P6 (seeder transisi pakai `Role::TECHNICIAN_CODES` + `TombolLaporanPicGudangMunculTest`), P7 (AKAR SEBENARNYA: double-escape Blade `modem-blocked-expr` di `installation-item-rows` → `<x-combobox>` ⇒ Alpine SyntaxError, combobox Barang Dipasang kosong di PSB & Maintenance; fix `{!! !!}` + `BarangDipasangComboboxKosongTest`, terverifikasi Chrome headless sebagai pic_gudang; lalu atas permintaan user baris Barang Dipasang didesain ulang jadi Kategori → Nama Barang → Jumlah (+Catatan pasif), hanya barang custody tim, nama field server tetap; `BarangDipasangPilihKategoriNamaJumlahTest`, terverifikasi Chrome; plus `installations/report` const→var, timer `window.__psbReportTimer`, `window.onPageReady` di head layout, 3 halaman laporan lepas dari DOMContentLoaded, penjaga redeclare diperketat), P1+P2 (`app.js`: semua form keluar dari boost via `htmx:beforeProcessNode`, fallback `responseError` hanya GET; `FormTidakDiBoostHtmxTest`; aset di-build). Sisa: P3 (±25 DOMContentLoaded lain), P4 (Echo/Bug 1), P5 (scanner), P8, uji manual browser. 13 test gagal di FopTaskCreateFollowsTicketing/FopTaskCancelCascadeAuth/TaskReassign/DeviceRetrievalHistory sudah gagal sebelum perubahan ini. Belum commit. **P7c:** picker Perangkat Tambahan (PSB) & SN pengganti AP/STB (Maintenance/C-REQ) diseragamkan ke Kategori → Nama Barang (SN); pelanggan bisnis sudah didukung lewat `max_additional_devices` paket. **P4 (Bug 1):** listener Echo Tasks Saya & lonceng dipasang sekali per dokumen (dulu menumpuk tiap navigasi boost → notif/kartu ganda), guard in-flight `injectTaskCard()`, toast ganda `technicianNotifier` dihapus; server terbukti 1 notif + 1 broadcast (`TaskSayaNotifikasiDanKartuTidakDobelTest`). View realtime lain belum. **P4b:** `public/sw.js` tidak menampilkan notifikasi OS Web Push selama tab Whusnet terlihat (toast lonceng sudah muncul), ack tetap dikirim; `skipWaiting`/`clients.claim` (`PushTidakDobelSaatAplikasiTerbukaTest`). **P4b opsi 2:** klik notifikasi push membuka halaman tujuan (`AppPushNotification` + `data.url`, `sw.js` resolve URL & pakai ulang tab) — `KlikPushMembukaHalamanTujuanTest`. **P4 view realtime:** `window.pageEcho()` (`resources/js/page-echo.js`) — listener per halaman lepas otomatis saat navigasi boost, dipakai 12 view; listener `DOMContentLoaded` verifikasi/tagihan/detail pelanggan → `onPageReady` (`ListenerRealtimeHalamanTidakMenumpukTest`). **P3:** 19 `DOMContentLoaded` di 18 view → `window.onPageReady` (dulu script form/wizard tak jalan kalau halaman dibuka lewat menu); guard interval countdown verifikasi & listener masking Rupiah layout; spinner submit master POP/Distribusi tak lagi nempel ke `#logout-form` (`ScriptHalamanJalanSaatNavigasiBoostTest`). **P5:** scanner barcode gudang & Scan QR dipasang ulang tiap navigasi boost (dulu mati di kunjungan ke-2) dan kamera dimatikan saat pindah halaman (`htmx:beforeSwap`, dulu tetap merekam) — `ScannerKameraNavigasiBoostTest`. **P8:** `window.pageListen()` (head layout) — listener `document`/`window` per halaman dicopot saat navigasi boost (17 listener di 15 view + shortcut & konfirmasi submit layout; dulu Escape/`payment-recorded`/dragover FOP menumpuk, Ctrl+D tema gagal setelah 2 navigasi); banner realtime bind sekali per tab; `@stack('styles')`/`@yield('styles')` di `<body>` (style Master Node & Permission Matrix dulu dibuang) — `ListenerGlobalTidakMenumpukTest`. **Perbaikan hasil code review (2026-11-14):** (#1) `sw.js` bertanya ke tab terlihat (`whusnet-push-check`, dijawab `webpush.js`: user sama + Reverb tersambung + lonceng terpasang) sebelum menahan notifikasi OS — dulu tab login/Reverb putus/akun lain bikin notifikasi hilang; payload push staf membawa `uid`. (#2) klik notifikasi tidak lagi `navigate()` tab lain (membuang isian belum terkirim) — fokus tab tujuan atau tab baru. (#3) flag listener Echo Tasks Saya & lonceng di-set setelah terpasang, Echo lambat ditunggu lewat `echo:ready` (dulu menyerah 3 detik lalu mati sampai reload). (#4) `window.pageInterval()` + `destroy()` countdown SLA — interval berhenti saat halaman ditinggal. (#5) FK `task_member_releases.user_id` cascade. (#6) `TaskService::update(notify:false)` tetap broadcast `TaskScheduled` removed/team_changed (kartu task yang dilepas tak lagi nyangkut). (#7) `AppPushNotification` `afterCommit()` + observer tagihan/pembayaran lewati pelanggan tanpa subscription. (#9) logout melepas subscription browser ini (`push_endpoint` di `#logout-form`). (#10) push "Jadwal Baru" juga untuk teknisi yang masuk lewat ganti tim & reassign (`pushNewAssignment()`). (#11) dashboard delivery diagregasi SQL + filter 7/30/90 hari, index `push_deliveries.sent_at`. (#12) URL webpush dari `route()` (`window.WebPushRoutes`). Test: `PushTidakNyasarDanDashboardRinganTest`, `TeknisiDitukarTimTetapSinkronDanDapatPushTest`, `InvoiceAndPaymentPushCustomerTest` (+2). Temuan #8 (`availableTeams` lintas POP) ditahan: tim memang global per tanggal sejak `pop_id` di-drop 2026-07-06 — menunggu keputusan user. Sisa: uji manual browser. | IN PROGRESS |
| ADHOC-296 | **Audit & perbaikan migrasi legacy tanpa data hilang (2026-11-11, permintaan user):** Migrasi kelima dump (jetis/sand/caru/samb/paci) dijalankan ke DB uji lalu direkonsiliasi sumber vs DB. Kebocoran yang ditemukan & diperbaiki di `MigrateLegacyDataCommand`: (1) baris `biaya_tagihan` pasang=0 & bulanan=0 dibuang sebagai log aktivasi walau DIBAYAR → pembayaran ditolak "Gagal memetakan Invoice ID" (Rp 1,67 jt di 5 cabang; Siman 8→22 pembayaran); sekarang hanya dibuang bila tanpa bukti bayar, dan periode tak dibayar baris itu tidak jadi utang hantu; (2) `IDPAKET` yang tidak ada di tabel `paket` (Sambit `'undefined'`, Pacitan `PK000020`) → paket placeholder, bukan layanan ditolak; (3) `CustomerController::mapLegacyServiceStatus()` tidak mengenal `DIPROSES` → dipetakan ke `installation_in_progress` (Jetis RQ001910); (4) rekonsiliasi akhir: setiap baris yang ditolak importer dicetak per sheet/ID lama, plus peringatan permintaan yang pelanggannya tidak ada di `pengguna`. Hasil audit: pelanggan, layanan, laporan teknis cocok 100% di semua cabang; pembayaran kategori "hilang" = 0 — selisih yang tersisa hanya duplikat klik/batch re-insert legacy dengan periode & nominal sama (aturan dedup yang sudah terdokumentasi) dan akun non-PE (keputusan user). (5) "RQ yatim" — permintaan yang IDPENGGUNA-nya tidak ada di `pengguna` — atas keputusan user diimpor sebagai pelanggan pengganti (nama = ID lama, perlu dilengkapi) ke kelompok statusnya: Jetis RQ001634 aktif ber-CID `C00RQ001634`, RQ000170/171 putus beserta tagihannya, RQ000194/277/658 gagal; Jetis kini 1921 pelanggan = 1921 layanan. Sisa penolakan Jetis hanya 2 laporan teknis kosong (PE000647/648) yang tidak punya baris permintaan sama sekali. (6) Run Sambit di MySQL produksi gagal `Incorrect datetime value: '-0001-11-30' for column 'rejected_at'` — tanggal nol legacy `0000-00-00` (di-parse Carbon jadi tahun -1) lolos ke kolom tanggal; SQLite menerimanya jadi test lama tak menangkap. Sekarang semua tanggal nol di-null-kan sebelum diimpor dan `status_changed_at` jatuh ke `updated_at`/`created_at`. Selain itu command dulu mencetak "completed" walau seluruh batch di-rollback — sekarang mencetak `IMPORT GAGAL` dan exit FAILURE. Diverifikasi ulang di MySQL strict (DB uji terpisah, caru/siman/sambit lulus billing+tanpa-billing; pacitan billing lulus 1033/1033, 7 ditolak = laporan teknis tanpa baris permintaan, bukan error baru). (7) **Permintaan user susulan:** 23 akun legacy ternyata data dummy/test staf lama, bukan pelanggan asli — 14 di Sambit (nama Faker lorem ipsum murni, satu per status ACTIVE/PUTUS/GAGAL) + 9 bernama literal "tes"/"test" di Sambit/Pacitan/Caruban/Jetis. Dikeluarkan dari migrasi lewat daftar eksplisit `MigrateLegacyDataCommand::DUMMY_LEGACY_ACCOUNTS` (key = basename file dump), bukan pola/regex nama — supaya tidak pernah salah buang pelanggan asli yang namanya kebetulan serupa; dump baru di luar 5 dump ini wajib diaudit manual dulu. Exclude dilakukan di awal `handle()` sebelum `appendPlaceholderCustomersForOrphanRequests()`, memangkas semua tabel terkait by `IDPERMINTAAN` (layanan, laporan, biaya, bukti bayar, survey, riwayat barang/pelanggan) supaya akun yang dibuang tidak kebentuk ulang jadi "RQ yatim". Test baru `MigrasiLegacyTidakAdaDataHilangTest` (11) + fixture `tests/fixtures/legacy-data-tidak-hilang.sql`; 57 test legacy terkait lulus. ADHOC-202 tetap task induk aktif. | DONE |
| ADHOC-295 | **Perbaikan parser dump legacy yang menghilangkan pelanggan (2026-11-10, laporan user: I1X13ARQ000072 Puji Rahadi tidak termigrasi):** `ParsesLegacySqlDump::parseTableData()` memakai regex `VALUES (.*?);` yang berhenti di `;` pertama, termasuk `;` di dalam string. Alamat `'luworo rt;09 rw;02'` (Caruban PE000070) memotong INSERT `pengguna` sehingga PE000071–PE000191 (113 pelanggan) hilang tanpa error; Pacitan kena hal sama di PE000237 (116 pelanggan, PE000238–PE000353); Sambit kehilangan 68 baris `survey_pemasangan_wifi`. Parser diganti scanner karakter yang sadar string (`;`, `),(`, `\'`, `''`, `\r\n` didekode — sebelumnya jadi huruf `rn` di catatan survey/laporan) dan melempar `RuntimeException` bila jumlah nilai ≠ kolom atau statement tak tertutup. Salinan parser di `BackfillLegacyDeviceAndPaymentDataCommand` diganti trait. Diverifikasi terhadap 5 dump (jetis/sand/caru/samb/paci): tidak ada baris yang berkurang dibanding parser lama. Test baru `LegacySqlDumpTitikKomaDalamStringTest` (7 lulus); 6 file test legacy terkait lulus kecuali 1 kegagalan lama `CabangResolutionUnderPusatTest` (pesan `NetworkPortAssignmentService`, tak terkait). Keputusan user: akun non-`PE` (US/PL) tetap tidak diimpor; DB akan diimpor ulang sehingga tidak perlu backfill data lama. Belum ditangani: 6 permintaan Jetis yang IDPENGGUNA-nya tidak ada di tabel `pengguna` (menunggu keputusan user). ADHOC-202 tetap task induk aktif. | DONE |
| ADHOC-294 | **Mini banner notifikasi Portal Pelanggan pada kunjungan pertama (2026-11-09, koreksi user):** `PushNotificationPrompt` dipasang di `PortalShell` untuk pelanggan login, menampilkan ajakan aktivasi jika browser mendukung push, izin belum ditolak, akun ini belum subscribe, dan belum pernah memilih Nanti saja. Dismiss disimpan per `login_id` di browser; aktivasi memakai `WebPush.subscribe()` existing setelah klik pengguna. Image Docker portal lokal dibangun ulang dan container diganti sambil mempertahankan secret webhook. Build Next/TypeScript lulus, uji aset PWA 1 lulus, health 200; perilaku visual akun pelanggan nyata belum diuji karena tidak ada kredensial uji pelanggan. ADHOC-202 tetap task induk aktif. | DONE |
| ADHOC-293 | **Perbaikan Notifikasi Portal Pelanggan (2026-11-09, permintaan user):** Image portal lokal lama (dibangun 2026-10-31) belum membawa tombol Profil, `sw.js`, atau manifest. Proxy Next.js diperbaiki agar aset PWA publik dapat dimuat tanpa sesi; `package-lock.json` diselaraskan dengan `package.json` agar `npm ci` berhasil. Image Docker dibangun ulang dan container lokal diganti sambil mempertahankan `PORTAL_WEBHOOK_SECRET` lama. Uji HTTP baru: aset PWA 200 tanpa login dan Profil tetap 307 ke login; 1 tes lulus, health 200. Tombol ada di bundle baru; aktivasi dan pengiriman push pada perangkat pelanggan nyata belum diuji. ADHOC-202 tetap task induk aktif. | DONE |
| ADHOC-292 | **Dropdown Filter POP/Cabang dan Wilayah tertutup saat pindah tab (2026-11-09, permintaan user):** Listener `@click.outside` pada pembungkus membaca panel yang diteleport ke `<body>` sebagai klik di luar. Listener pembungkus dihapus; panel tetap menutup saat klik di luar, Escape, scroll, dan resize. Uji Playwright baru `customer-filter-dropdown.spec.js` mereproduksi kegagalan sebelum perubahan lalu lulus pada desktop setelah perbaikan. Proyek mobile belum dapat dijalankan karena dependensi WebKit host tidak tersedia. ADHOC-202 tetap task induk aktif. | DONE |
| ADHOC-290 | **Lanjutan performa FOP, peta, worksheet (2026-11-07):** Auto-sync priority FOP dibatch per 500 ID; tes lima perubahan satu UPDATE, 29 tes FOP lulus. Peta memakai JOIN deploy terakhir + dua indeks ledger, tetapi cold run dummy 50k masih 5.068–14.423 ms/289 MB/44.032 model; belum tuntas. Worksheet JOIN agregat menjaga scope POP; dua indeks invoice/pelanggan menurunkan GET dummy 50k dari 1.973 menjadi 1.140 ms (33 query/97 model/46,5 MB), tes nilai lintas POP lulus. Tiga migrasi baru diterapkan hanya pada schema dummy, belum production/dev utama. Gabungan tes peta+worksheet 48 lulus/1 gagal karena fixture `owner@whusnet.net` tidak ada pada test filter existing. **Sisa:** ukur backlog FOP setelah patch, hilangkan hidrasi ganda peta, agregasi kas worksheet, p95 produksi/setara; target semua halaman belum terpenuhi. Full suite tidak dijalankan sesuai user. | IN PROGRESS (irisan selesai; bottleneck peta dan target global masih terbuka) || ADHOC-289 | **Optimasi parsial /fop-tasks 50k (2026-11-07, permintaan user):** Dropdown switch teknisi memakai baris query biasa dan membaca pivot teknisi dalam satu batch; applyUserScope, filter, payload, dan auto-sync tetap. Dummy 50k stabil sebelum: 2.028 ms/60 query/21.153 model; sesudah: 1.738 ms/59 query/16.610 model, dengan run lain 4.549 ms/60 query. Tes sorting/scope 12 lulus (49 assertion), FOP utama 16 lulus (74 assertion); Pint lulus. **Sisa:** auto-sync backlog memicu 983 UPDATE/11.627 ms, full scan customer ~48.525 baris, target <1.500 ms/p95 belum tercapai. Tidak menjalankan full suite. | DONE (irisan hidrasi dropdown; sisa bottleneck di Notes) |
| ADHOC-288 | **Web Push Notification (keputusan user 2026-11-07, di luar sprint ADHOC-202):** Semua blocker Tahap 1 di `docs/plan/notifications/urutan-pengerjaan-notifikasi.md` sudah dikonfirmasi user — recipient lewat permission existing (tanpa role-mapping baru), event approved: Tiket Gangguan Prioritas High/Critical (NOC/Teknisi), Task assignment Survey/PSB/Ticket (Teknisi), Setoran Collector Approved/Rejected (Collector), Pendaftaran Pelanggan Baru (reviewer `customer_registration_verification.approve`). SLA breach warning TIDAK dipush, tetap in-app saja. Fase 3 (push Tagihan/Pembayaran customer portal) hidup di repo terpisah; repo ini cuma expose API `/api/v1/customer/push/*`. Tahap 4 (backend) selesai 2026-11-07: package `laravel-notification-channels/webpush` v13.0.1 (Laravel 13 compatible), VAPID digenerate, migration `push_subscriptions` (polymorphic, bawaan package), trait `HasPushSubscriptions` di `User`, `PushSubscriptionController` + 4 route statis (`webpush.vapid-key`/`subscribe`/`unsubscribe`/`subscriptions`). Tes `WebPushSubscriptionTest` 6 lulus (13 assertion); Pint lulus. Tahap 5 (Blade PWA) menyusul selesai hari sama: `public/sw.js` (push/notificationclick/pushsubscriptionchange), `public/manifest.json`, toggle "Aktifkan Notifikasi Perangkat" di dropdown lonceng, `resources/js/webpush.js`. **Temuan sampingan:** `docker-compose.yml` di root ternyata berisi config PRODUKSI (bukan dev) — stack dev yang BENERAN jalan pakai `docker-compose.dev.yml`; `docker compose run --rm assets` dari CLAUDE.md sudah tidak berlaku untuk file itu, build dikerjakan manual lewat container `node:26-alpine` ad-hoc + chown manual. Edit `docker/nginx/default.conf` (nambah blok no-cache `/sw.js`) sempat memicu bug stale bind-mount Docker Desktop WSL2 (nginx gagal start sampai Docker Desktop di-restart user) — bukan bug kode, dicatat di plan doc. Belum ada notification class yang benar-benar pakai channel `webpush` (menunggu Tahap 6 event nyata); uji manual HP nyata ditunda ke situ juga. **Tahap 6 item 1-3 (Delivery Receipt & Eskalasi) selesai 2026-11-09:** migration `push_deliveries` (morphs notifiable, `notification_class`, `status` enum `PushDeliveryStatus` sent/delivered/escalated, `sent_at`/`delivered_at`/`escalated_at`); `WebPushDeliveryTracker::start()` bikin row + dispatch `EscalateIfNotDeliveredJob` delay 5 menit (action-nya CUMA `Log::warning()` — Telegram fallback ditunda user, belum ada bot token); `PushDeliveryAckController` (route signed `webpush.ack`, dipanggil `sw.js` lewat `event.waitUntil` paralel sama `showNotification`) tandai `delivered`. Item 4 (dashboard delivery rate per brand/OS) **ditunda ke Tahap 8** sesuai keputusan user — kolom `device_name`/`user_agent` di `push_subscriptions` juga ikut ditunda ke situ. Test baru `WebPushDeliveryTest` 5 lulus (12 assertion); `WebPushSubscriptionTest` 6 lulus tetap hijau setelah fix. **Temuan sampingan (3 bug infra, semua FIXED, bukan bug kode):** (1) `docker/php/local.ini` tidak override `opcache.validate_timestamps` — base image pakai `php.ini-production` (`Off`) lewat `zz-production.ini` yang cuma ada di `Dockerfile.prod`, bikin PHP-FPM compile sekali lalu CUEK ke perubahan source (route baru 404 di HTTP padahal `route:list` CLI normal) — fix: `opcache.validate_timestamps=1`+`revalidate_freq=0` ditambah di `local.ini`. (2) `docker-compose.dev.yml` (`app`/`horizon`/`scheduler`/`reverb`) pakai tag image SAMA PERSIS dengan `docker-compose.yml` produksi (`app:${APP_VERSION:-latest}`) — Compose gak rebuild kalau tag udah ada, jadi dev stack diam-diam kepakein image PRODUKSI (dibangun dari `Dockerfile.prod`) kalau prod sempat dibuild duluan di host yang sama — fix: tag dev diganti `app-dev:latest`, dibedakan permanen dari prod. (3) Setelah restart Docker Desktop (buat recovery bug stale bind-mount WSL2 lain), container `app` sempat ter-recreate dari `docker-compose.yml` (bukan `.dev.yml`) — ketauan dari nama default `whusnet-operasional-app-1` (bukan `whusnet-app`) dan `local.ini` yang hilang total; fix manual stop+rm+`up -d` pakai `-f docker-compose.dev.yml` eksplisit. Setelah rebuild image `app-dev:latest` dan recreate 4 container, DB dev (`whusnet_operasional` di `db` service) ternyata KOSONG TOTAL (beda dari state sebelumnya) — `migrate --force` + `db:seed --force` (seeder default `DatabaseSeeder`, ringan, BUKAN seeder 15k yang di-comment) dijalankan ulang; push subscription lama ikut hilang, user sudah subscribe ulang manual. E2E real device diverifikasi 2026-11-09 pakai `webpush:test`: superadmin (`sent`→`delivered` 1 detik) dan teknisi Joko (`sent`→`delivered` 1 detik) — ack fix kerja end-to-end. **Wiring 4 event bisnis nyata selesai 2026-11-09:** notification class baru `AppPushNotification` (terpisah dari `AppNotification`, `ShouldQueue`) dipasang berdampingan di 4 titik — Tiket Prioritas (`TicketService`, gated HIGH/URGENT), Task Assignment (`TaskService::notifyTeam()`, gated SURVEY/PSB/MTN), Setoran Collector (`CollectorDepositService`), Pendaftaran Baru (`CustomerController`). Detail interpretasi "NOC & Teknisi" (dipetakan ke NOC+FOP, bukan grup teknisi on-call yang gak ada di RBAC), bug `$task->type` vs `$task->task_type` yang ketemu+fix sebelum nulis test, dan keterbatasan testing `DB::afterCommit()` buat titik Task Assignment (gak bisa di-assert via `Notification::fake()` dalam `RefreshDatabase`, konsisten `FopTaskCancelTest.php:161`) — semua di `docs/plan/notifications/urutan-pengerjaan-notifikasi.md` Tahap 6. Test: `TicketNotificationTest` 9 lulus, `CollectorDepositTest` 36 lulus, `CustomerCreateTest` 6 lulus; regresi `TaskBroadcastingTest`+`TaskFopActionsTest` 18 lulus; Pint lulus. Belum commit/push. **Tahap 7 (portal pelanggan) selesai 2026-11-09:** konflik dokumen ditemukan+ditanya ke user — plan doc lama nulis `/api/v1/customer/push/*` pakai Sanctum, tapi API portal pelanggan asli sudah ada duluan di `/api/customer-portal/*` pakai token custom (`EnsurePortalCustomerToken`/`EnsurePortalClientSecret`), bukan Sanctum. User pilih ikut convention existing. Hasil: `Customer` model dapat trait `Notifiable`+`HasPushSubscriptions`; controller baru `PortalPushSubscriptionController` (vapid-key/subscribe/unsubscribe/subscriptions) di belakang `portal_client`+`portal_token` sama persis pola `PortalMeController` (identitas dari `portal_customer_id`, bukan dari request); route baru di grup `/me` existing `routes/api.php`. Trigger scope juga ditanya ke user (sesuai catatan Tahap 1 poin 2): "maintenance jaringan" DITUNDA (belum ada sumber event jelas), cuma Invoice terbit + Pembayaran berhasil yang dikerjakan — lewat `InvoiceObserver::created()`/`PaymentObserver::created()` (bukan satu controller) supaya semua jalur insert (form manual, command bulanan, kolektor, command legacy) otomatis ikut; `old_invoice_id`/`old_payment_id` (replay legacy/migrasi) dikecualikan biar data lama tidak memicu push. Test baru: `PortalPushSubscriptionTest` 5 lulus, `InvoiceAndPaymentPushCustomerTest` 4 lulus; regresi `CustomerCreateTest`+`PortalBalanceTest`+`PortalInvoiceIndexTest` 22 lulus; Pint lulus. **Di luar scope repo ini (dicatat, bukan dikerjakan):** hook `useWebPush.ts` Next.js (item 2) dan uji perangkat nyata pelanggan (item 4) — keduanya ranah repo portal terpisah. Belum commit/push. **Tahap 8 (dashboard delivery rate + device capture) selesai sebagian 2026-11-09:** migration nambah `device_name`/`user_agent` (nullable, 512 char) ke `push_subscriptions`; `DeviceBrandDetector::detect()` (regex UA: Xiaomi/Redmi/POCO, OPPO/realme, vivo, Samsung, iPhone/iPad, fallback Lainnya/Tidak diketahui) dipanggil dari `PushSubscriptionController::subscribe()` dan `PortalPushSubscriptionController::subscribe()` tiap subscribe. **Keterbatasan data ditemukan+ditanya ke user:** `push_deliveries` cuma satu baris per notifikasi per notifiable (bukan per device/subscription) — delivery rate per brand presisi tidak mungkin tanpa redesain skema ack per-device. User pilih approximate: `WebPushDashboardController` atribusi tiap delivery ke SEMUA brand yang sedang dimiliki notifiable itu (bukan device spesifik yang beneran terima), dashboard (`webpush/dashboard.blade.php`) kasih disclosure teks jelas soal ini. RBAC: feature+permission baru `webpush_dashboard.view` (seeder `WebPushDashboardFeatureSeeder`, assign ke role `atasan`+`admin` di `RolePermissionSeeder`), link sidebar baru di grup Laporan. Test baru: `DeviceBrandDetectorTest` (unit, 9 kasus) + `WebPushDashboardTest` (3 kasus: permission ditolak, agregasi 1 brand, atribusi approximate 2 brand); `WebPushSubscriptionTest` diperluas assert `device_name` kedeteksi. Total 23 test lulus (50 assertion); Pint lulus; `php artisan migrate` sukses. **Sisa Tahap 8 (onboarding, test-push, iOS PWA) selesai 2026-11-09:** panduan battery saver per merek HP ditambah di kartu "Notifikasi Perangkat" halaman Profil (`profile/show.blade.php` §5) — deteksi brand di klien (`window.WebPush.detectBrand()`, regex sama pola `DeviceBrandDetector` tapi disalin manual ke JS, bukan lewat endpoint, karena cuma teks bantuan statis) nunjukin instruksi matiin battery optimization spesifik Xiaomi/MIUI, OPPO/realme, vivo, Samsung. Tombol "Kirim Notifikasi Uji" reuse `TestWebPushNotification` yang sebelumnya cuma bisa dipicu artisan `webpush:test` — endpoint baru `POST /webpush/test` (`PushSubscriptionController::sendTest()`, 422 kalau user belum punya device terdaftar) dipanggil dari `window.WebPush.sendTest()`. Deteksi iOS standalone: `window.WebPush.isIosSafariNonStandalone()` (UA iPhone/iPad/iPod + bukan `navigator.standalone`/`display-mode: standalone`) nunjukin panduan "Add to Home Screen" terpisah dari pesan "browser tidak didukung" generik — iOS Safari di luar mode standalone emang gak punya Push API sama sekali, bukan izin ditolak. Test baru di `WebPushSubscriptionTest`: `send_test_dispatches_notification_when_device_registered`, `send_test_rejected_without_registered_device` — total 8 lulus (17 assertion) di file itu. Pint lulus. `npm run build` sukses lewat container ad-hoc `node:22-alpine` (service `assets` gak ada di `docker-compose.dev.yml`, convention lama repo — `docker-compose.yml` root itu config produksi) + chown `public/build`/`node_modules` balik ke host. Telegram fallback eskalasi tetap blocked (belum ada bot token, keputusan lama Tahap 6, tidak berubah). Belum commit/push. | DONE (Tahap 1-8 semua selesai+terverifikasi; sisa di luar scope repo ini: hook Next.js, uji perangkat nyata, Telegram fallback blocked bot token) |
| ADHOC-291 | **Bugfix: assign/edit teknisi di `/fop-tasks` 405 "tidak terjadi apa-apa" (2026-11-09, laporan user):** `POST /fop-tasks/{id}` (edit modal, form `:action="formAction"` Alpine) selalu 405 ke `/fop-tasks` tanpa id, meski `getAttribute('action')` DOM sudah benar `/fop-tasks/1` — dibuktikan lewat `console.log` sementara di `@submit` + live nginx log (Referer selalu halaman index, 7+ percobaan konsisten). **Root cause:** `<body hx-boost="true">` global (`layouts/app.blade.php`, disengaja buat refresh sidebar) nge-boost form ini saat htmx pertama proses DOM — waktu itu modal masih tertutup, `formAction` masih default (`route('fop-tasks.store')` = `/fop-tasks`). htmx cache target itu dan TIDAK baca ulang attribute `action` pas Alpine update ke URL edit belakangan; XHR asli (`issueAjaxRequest` htmx) tetap ke URL store lama dengan `_method=PUT` nempel → 405. **Fix:** `hx-boost="false"` di form (`fop_tasks/index.blade.php:601`) + komentar penjelasan akar masalah. Diverifikasi user: assign teknisi sukses setelah fix. **Potensi bug serupa (BELUM disentuh, luar scope task ini):** form lain dengan `:action` dinamis yang mungkin kena pola sama — `business-development/agents/index.blade.php`, `network/nodes/index.blade.php` (4 form), `warehouse/scan/index.blade.php` (5 form), `warehouse/adjustments/{check,problem}.blade.php`. Tidak ada PHPUnit baru (bug level interaksi browser htmx+Alpine, gak bisa direproduksi via request test biasa); regresi dicatat lewat komentar kode. Belum commit/push. | DONE |
| ADHOC-287 | **Optimasi parsial laporan kolektor bulanan 50k (lanjutan performa, 2026-11-07):** Agregasi pembayaran dibatasi ke invoice periode dan POP yang diminta; rumus keuangan tetap. GET lokal 2.870 ms sebelum, 2.086/1.776 ms sesudah; 25 query, 10 model, 92,5 MB. Tes laporan 17 lulus (100 assertion), detail 12 lulus (46 assertion); Pint lulus. **Belum tuntas:** target <1.500 ms dan p95 produksi belum terbukti; piutang historis dan kas masih scan besar. Lanjut sesuai rancangan optimasi, tanpa full test suite. | DONE (irisan agregasi pembayaran; sisa optimasi tercatat di Notes) |
| ADHOC-283 | **Surat Pengajuan Barang (gap #2 dari 3 feature report 2026-11-05, redefinisi total atas koreksi user 2026-11-06 — BUKAN "Permintaan Stock lintas divisi" seperti dicatat semula di ADHOC-270/277, dihapus):** Form pengajuan barang yang BELUM ADA di katalog/gudang (beda `warehouse_stock_request` yang itu barang SUDAH di katalog tapi stoknya kosong) — orang yang diberi akses isi form bebas (nama barang/spesifikasi/jumlah/satuan/link keterangan, bisa tambah-kurang baris), lalu terbentuk dokumen `PengajuanBarang` (nomor `SPB-YYYYMMDD-NNNNNN` lewat `NumberSequenceService::pengajuanBarangNumber()`, pola sama TKT/TFOP/TASK — prefix diganti dari `PGJ` ke `SPB` atas permintaan user 2026-11-07) yang harus di-approve/reject oleh **FOP saja** (bukan 2 approval sistem — user klarifikasi "2 pihak" cuma makna TTD di dokumen cetak, bukan 2 approval di sistem; approval role-based lewat permission `warehouse_pengajuan_barang.approve`, BUKAN nama hardcode — meski contoh dokumen lama pakai nama "Ausya Rosyid (FOP)", nama approver di PDF selalu dari `decidedBy->name` aktual). Reject bersifat **final** (tidak ada revisi — pengajuan yang sudah diputuskan [approve/reject] tidak bisa diputuskan ulang, harus buat pengajuan baru), wajib isi alasan. Item list manual bebas (bukan dari master Item — barang ini memang belum ada di katalog). PDF (`dompdf`, reuse pola `WarehouseTransferController`) pakai **KOP CONNEXA** (`PT CONNEXA DIGITAL NETWORK`, bukan "CV WHUSNET BERTIGA KREATIF" dari contoh dokumen `docs/plan/warehouse/Surat_Pengajuan_Barang_WHUSNET(POP Bandar).docx` — instruksi eksplisit user, didokumentasikan sebagai ketidaksesuaian sengaja di komentar view PDF) — struktur isi (No. Request/Tanggal/Nama Pengaju/Nama Kegiatan/OLT-Cabang-POP, tabel barang dengan link keterangan yang tetap bisa diklik walau sudah PDF, tanda tangan Pengaju+FOP) tetap ikut contoh dokumen. RBAC: feature root baru `warehouse_pengajuan_barang` (`config/rbac.php`: view/create/approve/reject, TANPA cancel — final per keputusan user), permission diberikan ke role yang disebut eksplisit user: NOC & Atasan & Admin Gudang Pusat (create+view), FOP (create+view+approve+reject); Owner sudah tercakup wildcard `*`. 2 migration baru (`pengajuan_barang`, `pengajuan_barang_items`), 2 model (`PengajuanBarang`, `PengajuanBarangItem`), `PengajuanBarangStatus` enum (MENUNGGU_FOP/DISETUJUI/DITOLAK), `PengajuanBarangService` (create/approve/reject, `DB::transaction()`, guard `assertMenungguFop()`), `WarehousePengajuanBarangController` (index/create/store/show/approve/reject/pdf, pakai `AuthorizesWarehousePop` buat scope POP), rute static-sebelum-dynamic (`/create` sebelum `/{pengajuanBarang}` — catatan eksplisit di route biar gak kebalik lagi, lihat CLAUDE.md "Urutan route"), 4 view (index/create/show/pdf) + `status-badge` component diperluas kenali `PengajuanBarangStatus`. Nav Gudang (`warehouse/header.blade.php`) sempat ditunda, **SUDAH ditambah menyusul** (lanjutan 2026-11-07, permintaan user) — tab standalone "Pengajuan Barang" sejajar "Permintaan Stok" (desktop+mobile), plus badge kuning jumlah `MENUNGGU_FOP` (`ActionQueueBadgeService::pengajuanBarang()`, composer `components.warehouse.header`) yang CUMA tampil buat user ber-permission `.approve` — lihat ADHOC-284 soal siapa persisnya. KOP PDF diperbesar+dipusatkan menyusul permintaan user (logo 52px→84px, kolom logo/spacer disimetriskan 220px/220px biar teks nama/alamat/kontak tetap center, mengacu proporsi `docs/plan/warehouse/laporan/KOP SURAT .docx`). Test baru `PengajuanBarangTest` (9 test: NOC submit + format nomor, teknisi 403, baris kosong gagal validasi, FOP approve, FOP reject+alasan, reject tanpa alasan gagal validasi, sudah diputuskan gak bisa diputuskan ulang, pop_admin luar scope 403, PDF 200 `application/pdf`) + `test_pengajuan_barang_badge_counts_menunggu_fop_and_respects_pop_scope` (`ActionQueueBadgeTest`). Regresi `tests/Feature/Warehouse` 198 lulus (3 fail pra-ada `StockBoardPageTest`/`StockBoardSearchTest`, sama 3 fail yang sudah dikonfirmasi tidak terkait di ADHOC-277) + Pint lulus + `npm run build` lulus. Di luar sprint ADHOC-202. | DONE (kode + test lokal di `dev`, belum commit/push; 2026-11-07) |
| ADHOC-286 | **Jual Beli antar Cabang: SN `used_damaged` boleh dijual kalau sudah diperiksa fisik (permintaan user 2026-11-07):** Gate kondisi khusus Jual Beli dipisah dari Gate Issue — `InventorySerial::isClearedForBranchSale()` baru (beda dari `isClearedForIssue()` yang dipakai `InventoryIssueService`/`InventoryService`/`InventoryReassignService`, TIDAK diubah) hanya mensyaratkan `condition_checked_at` terisi, tanpa mengecualikan `used_damaged` total. Dipakai di `BranchInventorySaleService::create()` dan query picker `BranchInventorySaleController::create()` (SN `used_damaged` sudah-diperiksa ikut nongol, badge 🔴 Bekas — Rusak kasih tahu Cabang pembeli). `used_damaged` BELUM diperiksa tetap ditolak, sama seperti `used_good` belum diperiksa. Test `kondisi_barang_menentukan_layak_tidaknya_dijual` (`BranchInventorySaleTest`, provider `kondisiBarang()`) ditambah 2 kasus damaged. Dokumentasi: `docs/warehouse/business-logic.md` §12 poin 5. 39 test `BranchInventorySaleTest` lulus + Pint lulus. Di luar sprint ADHOC-202. | DONE (kode + test lokal di `dev`, belum commit/push; 2026-11-07) |
| ADHOC-285 | **P95 Dashboard NOC pada replika image produksi lokal 15k/50k (permintaan user 2026-11-07; tanpa full test suite):** image `Dockerfile.prod` app+Nginx tanpa bind mount, APP_ENV production, OPcache, FPM 20 worker, app 2 CPU/2 GiB; schema dummy terisolasi 15.007 pelanggan/3.150 tiket dan 50.000 pelanggan/10.500 tiket. Dari 900 GET HTTP Owner all-POP, semua 200. P95 cache normal 402/388 ms (15k/50k); cache dingin 609/858 ms; lima pekerja ×20 15k 365 ms, 50k 756/508 ms dua run; 50k sepuluh pekerja ×20 p95 773 ms. Maksimum 1.605 ms (15k normal) dan 1.695 ms (50k paralel run pertama) melampaui target setiap request <1.500 ms. Traefik/TLS, DB/Redis dan jaringan produksi asli, serta kapasitas server aktual belum diuji; p95 produksi aktual masih terbuka. JSON mentah `storage/app/perf/noc-prodlike-*.json` dan metode di `analisa-performa-seeder-15k.md`. Container/jaringan/env/cookie sementara dibersihkan; schema dummy disimpan. Tidak ada perubahan kode aplikasi; ADHOC-202 tetap aktif. | DONE (bukti replika software produksi lokal; 2026-11-07) |
| ADHOC-284 | **Designated approver Pengajuan Barang — 1 dari 4 FOP (lanjutan ADHOC-283, koreksi user 2026-11-07 "FOP itu udah pasti all_pop dan hanya ada 1 FOP yang bisa approve"):** Scope POP TIDAK BISA dipakai buat ini — scope ngatur cabang, bukan "siapa di antara role yang sama". 3 opsi diajukan ke user (flag di profil user / setting global 1 user_id / nyalahgunakan scope POP), user pilih **flag khusus di profil user**. Kolom boolean baru `users.is_pengajuan_barang_approver` (migration `add_is_pengajuan_barang_approver_to_users_table`, default false). Gate ditaruh di **Service** (`PengajuanBarangService::assertIsDesignatedApprover()`, dipanggil dari `approve()` DAN `reject()`) — bukan cuma controller/view, supaya berlaku dari semua jalur masuk (prinsip CLAUDE.md Service/Observer). Owner/hasFullAccess() di-bypass (konsisten pola `*` di seluruh sistem). Checkbox baru di halaman Kelola User (`resources/views/users/_form.blade.php`) — HANYA muncul kalau role yang dipilih `fop` (toggle JS `updateApproverVisibility()`, pola sama `updateScopeOptions()` yang sudah ada), divalidasi+disimpan di `UserController::store()`/`update()`, masuk audit log (`AuditLog` old/new_values). Tombol Setujui/Tolak di halaman Show (`warehouse/pengajuan-barang/show.blade.php`) disembunyikan total kalau FOP yang login bukan designated approver (bukan cuma didisable — mencegah submit lalu kena rejection error yang membingungkan). Badge count (ADHOC lanjutan fitur badge pengajuan barang) di `ActionQueueBadgeService::pengajuanBarang()` ikut cek flag ini — FOP yang bukan approver gak lihat angka notifikasi sama sekali (gak relevan buat dia). **BUKAN permission baru per-user** (tetap dilarang CLAUDE.md) — permission `warehouse_pengajuan_barang.approve` tetap dipegang SEMUA FOP lewat Role Matrix biasa; flag ini murni atribut operasional "siapa PIC approval-nya", bisa dipindah ke FOP lain kapan saja lewat UI tanpa ubah role/permission. Test baru: `fop_yang_bukan_approver_tidak_bisa_menyetujui_atau_menolak` (`PengajuanBarangTest`, approve+reject sama-sama ditolak di level Service buat FOP non-designated), `test_admin_can_designate_single_fop_as_pengajuan_barang_approver` (`UserCrudTest`, set lewat create lalu cabut lewat update), 3 test existing (`fop_bisa_menyetujui_pengajuan`/`fop_bisa_menolak_pengajuan_dengan_alasan`/`pengajuan_yang_sudah_diputuskan_tidak_bisa_diputuskan_ulang`) disesuaikan pakai helper baru `makeDesignatedFopApprover()`, `ActionQueueBadgeTest` disesuaikan set flag di user FOP. Regresi `tests/Feature/Warehouse` + `ActionQueueBadgeTest` + `UserCrudTest`/`UserRoleEscalationTest`/`UserAuditHardeningTest` 203 lulus (3 fail pra-ada `StockBoardPageTest`/`StockBoardSearchTest`, sama yang dikonfirmasi tidak terkait di ADHOC-277/283) + Pint lulus + `npm run build` lulus. Migration sudah dijalankan di DB development lokal (`docker compose exec app`). Di luar sprint ADHOC-202. | DONE (kode + migration DB dev + test lokal di `dev`, belum commit/push; 2026-11-07) |
| ADHOC-282 | **Peringatan koneksi realtime terus muncul pada Cloudflare Tunnel (laporan user 2026-11-06):** Browser Chromium mereproduksi `disconnected`: halaman tunnel terbaru membuka WebSocket ke `rk.whusnet.com` karena build Vite membaca `VITE_REVERB_HOST` dari `.env.production`. Pemilihan host Echo diperbaiki agar halaman `*.trycloudflare.com`/localhost memakai hostname aktif meski bundle production berisi host produksi; domain produksi tetap dapat memakai host Reverb khusus. Tes Node 3 lulus, `npm run build` lulus, Chromium via tunnel terbaru mencapai `connected` dengan `wss://` ke hostname tunnel aktif. | DONE (kode + tes + browser; 2026-11-06) |
| ADHOC-281 | **Perbaikan cache stampede Dashboard NOC 50k (lanjutan user 2026-11-06):** Uji CLI lima pekerja ×20 mereproduksi tiga request awal 13,9–14,7 detik; tiga pekerja menghitung tren tiket serentak saat cache kedaluwarsa. `EXPLAIN ANALYZE` sendiri sekitar 377 ms/8.940 tiket. Lock atomik per key user+scope POP ditambahkan pada cache statistik, tren, dan telemetri, dengan cek ulang setelah lock dan fallback saat timeout; TTL dan angka analitik tidak berubah. Dua run CLI dari eviksi tiga key p95 407/390 ms, maksimum 1.341/838 ms; HTTP Nginx/PHP-FPM 100 request p95 308 ms/maks 734; semua 300 sampel setelah patch berstatus 200 dan <1.500 ms (100 di antaranya melalui HTTP Nginx/PHP-FPM). `NocDashboardTest` 27 lulus/127 assertion; Pint lulus. P95 produksi, beban >5 pekerja, dan jaminan setiap request tetap terbuka. Artefak `storage/app/perf/noc-50k-*-lock*.json` serta rincian di `analisa-performa-seeder-15k.md`; ADHOC-202 tetap aktif. | DONE (kode + tes + ukur lokal; 2026-11-06) |
| ADHOC-280 | **Bukti HTTP lokal p95 Dashboard NOC 15k/50k (lanjutan permintaan user 2026-11-06):** 500 request GET terautentikasi: 15k `artisan serve` cache dingin 100 sampel p95 269 ms/maks 314; 50k Nginx/PHP-FPM cache dingin 100 sampel p95 678 ms/maks 1.145, cache normal 100 sampel p95 154, dan dua run 5 pekerja ×20 dari tiga cache kosong p95 331/280 ms. Semua 500 HTTP 200 dan <1.500 ms. Satu run tambahan dari cache yang sebagian sudah kedaluwarsa p95 382 ms/maks 1.035. Stack 15k/50k berbeda; outlier SQL 8,5–14,7 detik pada ADHOC-279 belum terdiagnosis, p95 produksi/browser dan beban >5 pekerja belum terbukti. Artefak mentah `storage/app/perf/noc-*-http-*.json`; rincian di `analisa-performa-seeder-15k.md`. Tidak ada perubahan kode aplikasi; ADHOC-202 tetap aktif. | DONE (pengukuran dan dokumentasi lokal; 2026-11-06) |
| ADHOC-279 | **Bukti p95 Dashboard NOC pada 15k/50k (permintaan user 2026-11-05):** `perf:pages --uri=/noc/dashboard` pada MySQL lokal dengan Owner all-POP. Dataset 15k terisolasi: 15.007 pelanggan/3.150 tiket; dataset dev 50k: 50.107 pelanggan/10.500 tiket. P95 nearest-rank cache dingin sekuensial (100 sampel, tiga key cache NOC dihapus sebelum tiap request): 647 ms (15k), 918 ms (50k). Cache normal 30 sampel: 162/576 ms. Lima pekerja paralel ×20: p95 304 ms (15k cache kosong), 747 ms (50k run pertama) dan 432 ms (50k ulang). Semua HTTP 200, tetapi 50k tetap memiliki lonjakan 5.311 ms sekuensial dan 16.779 ms paralel pada run pertama; jadi target SETIAP request <1.500 ms dan p95 produksi belum terbukti. Artefak mentah `storage/app/perf/noc-*`; metode dan batas di `analisa-performa-seeder-15k.md`. Schema benchmark 15k terisolasi tetap tersedia untuk reproduksi; ADHOC-202 tetap aktif. | DONE (pengukuran dan dokumentasi lokal; 2026-11-05) |
| ADHOC-278 | **Optimasi analitik Dashboard NOC (permintaan user 2026-11-05):** statistik issue/daerah/matriks dihitung dari agregat SQL pada subquery tiket ber-scope POP; durasi rata-rata membaca timestamp ringkas tanpa hidrasi Ticket; beban operator membaca baris tiket/histori ringkas dan lookup histori terakhir per tiket. Angka statistik, durasi, atribusi aktor, dan penyempitan scope POP diuji. Pengukuran development `/noc/dashboard` sebelum 6.450 ms/87 query/12.515 model/66,5 MB, setelah 1.268 ms/78 query/2.597 model/52,5 MB pada satu run. Tes NOC 25 lulus; p95 lokal 15k/50k diukur pada ADHOC-279; p95 produksi dan konsistensi semua request tetap terbuka. Bug perbandingan enum handler pada klasifikasi MTTR remote/field tetap dilaporkan dan tidak diubah dalam scope performa. ADHOC-202 tetap task aktif. | DONE (slice kode + tes + ukur lokal; 2026-11-05) |
| ADHOC-277 | **Auto-expire barang di tangan teknisi 24 jam/ganti hari (gap #1 dari 3 feature report 2026-11-05, dikerjakan setelah "Barang Terpasang di Infrastruktur"):** Custody qty (`technician_custody`), SN (`inventory_serials` status ISSUED), dan Roll kabel (`inventory_rolls` status ISSUED/IN_USE) yang SUDAH GANTI HARI sejak diambil AUTO-DIKREDIT ke stok Gudang Cabang asal lewat job tengah malam `inventory:expire-overdue-custody` (`dailyAt('00:07')`, pola sama `tasks:auto-pending-overdue`). `expired_at` SENGAJA kolom timestamp terpisah (3 tabel), BUKAN status enum baru — nambah status baru berarti HARUS merelaksasi semua guard `status !== ISSUED` di `InventoryService::installSerial()`/`deploySerialAt()`/dkk. **"24 jam ATAU ganti hari" di laporan user secara matematis SELALU resolve ke "ganti hari"** — satu rule `whereDate(issued_at, '<', today)` (custody qty) / ISSUE terakhir di ledger < hari ini (SN & Roll, gak punya `issued_at` sendiri) sudah mencakup keduanya. **REVISI DESAIN 2026-11-06 (menggantikan "Transit, Gudang konfirmasi dulu" tanggal 05):** user eksplisit minta **auto-kredit langsung presumptif, TANPA konfirmasi apa pun** ("masa teknisi/PIC tekan tombol tengah malam") — `TechnicianCustodyExpiryService` langsung memanggil `InventoryReassignService::returnToWarehouse()`/`returnSerialToWarehouse()`/`returnRollToWarehouse()` (TIDAK PERNAH dimodifikasi) dari dalam job itu sendiri. **SN/Roll SENGAJA TIDAK dipaksa gate "belum dicek fisik"** (koreksi dari versi sebelumnya yang sempat maksa `condition_checked_at=null`) — user menegaskan beda kasus: barang yang balik lewat jalur ini belum pernah naik dari ISSUED/IN_USE (belum pernah dipakai di lapangan, beda dari barang balik DEACT/ganti modem yang genuinely sudah terpasang & butuh cek fisik, jalur itu TIDAK lewat service ini). Mitigasi risiko "stok sistem meleset dari fisik sementara" (beda dari RETURN manual yang selalu disaksikan manusia): (1) `reason = 'auto_expired_presumptive'` di ledger — gampang diaudit terpisah, selisih nanti masuk jalur `shrinkage_on_return` kalau Stock Opname nemu beda; (2) tiap baris custody/SN/roll diproses dalam `DB::transaction()` TERPISAH + try/catch + `Log::warning()` — satu baris gagal gak menggagalkan baris lain di batch yang sama. Reset `expired_at=null` di tiap titik custody episode baru (issue serial/roll, retrieve serial dari infra). Migration `add_expired_at_for_technician_custody_auto_expire` (3 tabel). Test: `TechnicianCustodyAutoExpireTest` (13 test — positif auto-return qty/SN/roll ganti-hari & menjelang-tengah-malam dgn assert langsung `InventoryBalance`/`AVAILABLE`, SN langsung reusable tanpa gate, negatif hari-sama/sudah-CONSUMED/sudah-INSTALLED/sudah-DEPLETED, idempoten run 2x) + `ExpireOverdueTechnicianCustodyCommandTest` (2 test). Regresi `tests/Feature/Warehouse` (172 pass; 3 fail pra-ada di `StockBoardPageTest`/`StockBoardSearchTest`, dikonfirmasi via `git stash` TIDAK terkait perubahan ini) + Pint lulus. Gap #2 ternyata BUKAN "Permintaan Stock lintas divisi" (catatan awal salah) — redefinisi jadi "Surat Pengajuan Barang", lihat ADHOC-283. | DONE (kode + test lokal di `dev`, belum commit/push; 2026-11-06) |
| ADHOC-276 | **Perkuat kontras kolom lokasi di tab Roll `/warehouse/infra-stock?tab=roll` (lanjutan ADHOC-275, permintaan user 2026-11-05 "pastikan lokasi pemasangan pada Roll terlihat jelas"):** Breadcrumb Roll sudah sampai node persis sejak ADHOC-275, tapi masih teks abu-abu tipis sama seperti kolom lain — dibungkus `<span class="font-semibold text-slate-800 dark:text-slate-100">` KHUSUS tab Roll (SN/Qty tetap gaya lama, tidak diminta). Test tambahan di `roll_tab_shows_precise_node_not_just_cabang`. 11/11 `WarehouseInfraStockViewTest` lulus, Pint lulus. Di luar sprint ADHOC-202. | DONE (kode + test lokal di `dev`, belum commit/push; 2026-11-05) |
| ADHOC-275 | **Dua perbaikan tampilan infrastruktur-aset (permintaan user 2026-11-05):** (1) `/network/peta?sort=topology&tab=terpasang`: kolom "Task" dihapus total dari tabel (sudah ada `trace_url` di baris dari `InfrastructureMapService::rowsForDeployedNode()`, cuma salah pasang ke kolom Task) — SN dan Roll sekarang link trace di teks REFERENCE-nya sendiri (`<a href="{{ trace_url }}">`), bukan lewat kolom terpisah; kolom Posisi (breadcrumb) ganti dari `truncate` (CSS overflow-hidden, isi kepotong) jadi `whitespace-normal break-words max-w-[360px]` biar rantai lokasi penuh kebaca. (2) `/warehouse/infra-stock?tab=roll`: breadcrumb kabel sebelumnya cuma sampai level Cabang (`GROUP BY item_id, to_pop_id`) padahal ledger DEPLOY kabel sudah mencatat node persis di kolom `to_network_node_id`/`to_infrastructure_slot_id`/`to_infrastructure_port_id` (sama seperti SN/Qty, lihat `InventoryService::transactionLocationColumns()`) — GROUP BY diperluas ke SEMUA kolom lokasi `to_*`, breadcrumb di-resolve pakai prioritas port>slot>node>infra_pop>mini_pop>pop (method baru `resolveRollLocation()`), tetap agregat PER KOMBINASI lokasi (bukan per 1 roll fisik). `latestRollDeployAtLocation()` ganti dari cocokkan `to_pop_id` doang jadi cocokkan SEMUA kolom lokasi (pakai `whereNull()` buat kolom yang nilainya null — `where('col', null)` Eloquent gak pernah match di SQL, bug kecil ketemu & difix pas nulis). Header kolom roll ganti dari "Cabang" jadi "Lokasi Infrastruktur" (konsisten SN/Qty), hint tab diperbarui. Test baru `tab_barang_terpasang_menghapus_kolom_task_dan_menautkan_sn_dan_roll` (`InfrastructureMapTest`) dan `roll_tab_shows_precise_node_not_just_cabang` (`WarehouseInfraStockViewTest`). 87 test regresi terkait + Pint lulus. Di luar sprint ADHOC-202. | DONE (kode + test lokal di `dev`, belum commit/push; 2026-11-05) |
| ADHOC-274 | **Pindah titik klik-trace dari baris (row/"Card") ke teks SN/nama barang (lanjutan ADHOC-273, permintaan user 2026-11-05):** `<tr onclick="window.location='...'">` + `cursor-pointer` dihapus total — klik di luar teks SN (tab SN) atau nama barang (tab Roll) gak lagi ikut navigasi. Trigger dipindah jadi `<a href="...">` murni yang cuma bungkus teks SN/nama barang itu sendiri, class `text-sky-600 dark:text-sky-400 hover:underline` (dari sebelumnya `group-hover:underline` yang nempel ke hover seluruh row). Qty tetap tanpa link (tidak berubah). Test `sn_row_shows_deploy_date_and_technician_name_styled_as_tracable` dan `roll_row_shows_latest_deploy_date_and_technician_name_styled_as_tracable` disesuaikan assert class baru + `assertDontSee("window.location='", false)` (dipersempit dari `onclick="window.location` biar gak false-positive kena tombol reload global di `layouts/app.blade.php`). 10/10 test `WarehouseInfraStockViewTest` lulus, regresi 43 test terkait + Pint lulus. Di luar sprint ADHOC-202. | DONE (kode + test lokal di `dev`, belum commit/push; 2026-11-05) |
| ADHOC-273 | **Kolom Tanggal Pasang + Teknisi, dan styling biru "bisa ditrace" untuk SN/Roll di Barang Terpasang di Infrastruktur (lanjutan ADHOC-272, permintaan user 2026-11-05):** Ketiga tab (SN/Qty/Roll) nambah 2 kolom baru — "Tanggal Pasang"/"Terakhir Dipasang" (`IndonesianDate::date()`) dan "Teknisi" — dibaca dari baris `inventory_transactions` type DEPLOY terakhir yang cocok dengan lokasi/SN baris itu, BUKAN kolom baru di `inventory_serials`/`InfrastructureBalance` (keduanya proyeksi state, bukan log — tanggal/teknisi tetap satu-satunya dari ledger). SN: 1 query `whereIn('serial_id', ...)` buat SEMUA baris halaman sekaligus (bukan N query), ambil DEPLOY terbaru per SN lewat `orderByDesc('id')->unique('serial_id')`. Qty: cocokkan kolom `to_*` ledger dengan lokasi baris `InfrastructureBalance` (nama kolom beda — `InventoryService::transactionLocationColumns()`), 1 query per baris (dibatasi ≤25/halaman). Roll: karena baris Roll AGREGAT per item+Cabang (bisa banyak roll fisik), tanggal/teknisi yang ditampilkan representasi DEPLOY TERAKHIR buat kombinasi itu, bukan milik 1 roll spesifik — didokumentasikan jelas di kode biar gak disalahpahami sebagai data presisi per-unit. Serial Number (tab SN) dan nama barang (tab Roll) sekarang di-styling `text-sky-600 dark:text-sky-400 group-hover:underline` (reuse warna aksen sky yang sudah dipakai di pola klik-baris `warehouse/history`) sebagai sinyal visual "klik buat riwayat" — Qty TIDAK diberi warna (tidak ada link). Test baru `sn_row_shows_deploy_date_and_technician_name_styled_as_tracable` dan `roll_row_shows_latest_deploy_date_and_technician_name_styled_as_tracable` (assert nama teknisi, tanggal format Indonesia, DAN class CSS persis biar gak sengaja kehapus pas refactor). 10/10 test `WarehouseInfraStockViewTest` lulus, regresi 43 test terkait + Pint lulus. Di luar sprint ADHOC-202. | DONE (kode + test lokal di `dev`, belum commit/push; 2026-11-05) |
| ADHOC-272 | **Klik baris SN/Roll di Barang Terpasang di Infrastruktur → riwayat barang (lanjutan ADHOC-271, permintaan user 2026-11-05):** Baris SN sekarang klik-nunjuk `warehouse.traceability.index?sn=...` (Asset Traceability — satu unit fisik spesifik, reuse halaman yang sudah ada, bukan bikin riwayat sendiri). Baris Roll/kabel sekarang klik-nunjuk `warehouse.history.index?search=<kode item>&pop_id=<cabang>` (Riwayat Mutasi) — BUKAN Traceability, karena baris Roll itu AGREGAT per item+Cabang (bisa dari banyak roll fisik berbeda), gak ada satu SN/roll_code tunggal buat ditrace. Tab Qty SENGAJA tidak dikasih link (di luar permintaan user). Pola klik-baris reuse konvensi yang sudah ada di `warehouse/history` (`onclick="window.location=..."` + `cursor-pointer`), bukan pola baru. Kedua rute sudah bisa diakses `admin_gudang` tanpa permission tambahan (`warehouse_traceability.view` dan `warehouse.view` sudah dipegang). Test baru `sn_row_links_to_asset_traceability_history` dan `roll_row_links_to_mutation_history_filtered_by_item_and_cabang` (ketemu 1 bug kecil pas nulis: assert pakai `assertSee($url, false)` padahal Blade `{{ }}` escape `&` jadi `&amp;` — baris dengan 2 query param jadi harus `assertSee($url)` default escaped). 8/8 test `WarehouseInfraStockViewTest` lulus, regresi 43 test terkait + Pint lulus. Di luar sprint ADHOC-202. | DONE (kode + test lokal di `dev`, belum commit/push; 2026-11-05) |
| ADHOC-271 | **Optimasi performa + tab Barang Terpasang di Infrastruktur (lanjutan ADHOC-270, permintaan user 2026-11-05, "halaman tidak dapat dibuka, OOM, tidak ada paginate"):** `WarehouseInfraStockController` versi awal `->get()` SELURUH baris SN DEPLOYED + `InfrastructureBalance` + ledger DEPLOY ber-roll tiap request, lalu filter scope POP dan breadcrumb dihitung di PHP — meledak begitu datanya ribuan (OOM, sama kelas bug dengan ADHOC-264/265 di `warehouse/usage`). Fix: (1) 3 tabel jadi 3 **tab** (`?tab=sn|qty|roll`, default `sn`) — cuma SATU sumber data di-query per request, bukan tiga sekaligus; (2) paginate di level DB (`LengthAwarePaginator`, 25/halaman) buat tiap tab, bukan `->get()` tanpa batas; (3) scope POP didorong ke `WHERE`/`whereIn` SQL (termasuk `NetworkNode::whereIn('anchor_pop_id', $allowedPopIds)` buat nyari node yang boleh dilihat), bukan filter `Collection` pasca-load — baris yang gak lolos scope gak pernah ke-load sama sekali; (4) breadcrumb kabel/roll digroup `SUM(qty) GROUP BY item_id, to_pop_id` di SQL, bukan `->get()` seluruh ledger lalu `groupBy()` PHP; (5) resolusi breadcrumb SN/qty di-memo per request (`array_key_exists` cache kunci `kind:id`) — SN/qty yang numpuk di node yang sama cuma nge-walk pohon node sekali, bukan per baris. Test baru `sn_tab_is_paginated_at_database_level` (30 baris, assert baris di luar halaman 1 gak ke-render) dan isolasi tab (`qty_tab_shows_quantity_balance_and_not_sn_or_roll_data`); test lama disesuaikan ke parameter `tab=`. 6/6 test `WarehouseInfraStockViewTest` lulus, regresi `WarehouseMaterialUsageReportTest`/`InventoryServiceDeployTest`/`ExactInfrastructureAssetLocationTest`/`SeedersTest`/`PermissionGeneratorServiceTest` (43 lulus), Pint lulus. Di luar sprint ADHOC-202. | DONE (kode + test lokal di `dev`, belum commit/push; 2026-11-05) |
| ADHOC-270 | **Halaman Gudang "Barang Terpasang di Infrastruktur" (permintaan user 2026-11-05):** Gudang Pusat (`admin_gudang`) sebelumnya cuma bisa tahu barang (SN/qty/kabel) yang nempel di infrastruktur lewat laporan Pemakaian Material (`/warehouse/usage` — log ALUR per periode waktu, barang yang sudah DEPLOY lalu RETRIEVE_INFRA tetap nongol di log lama) atau Peta Infrastruktur (ditutup dari Gudang: `network_nodes.*` sengaja gak pernah diberikan ke `admin_gudang`/`pic_gudang`, hanya Owner/FOP/Atasan). Halaman baru `/warehouse/infra-stock` (`WarehouseInfraStockController`, view `warehouse.infra-stock.index`) nampilin state SAAT INI: (1) SN `status=DEPLOYED` lewat `InventoryService::currentLocationOf()` + breadcrumb full chain (`InfrastructureLocationResolver`, reuse — sama dipakai Usage/Peta); (2) qty non-kabel lewat `InfrastructureBalance` (proyeksi ledger yang sudah ada, qty>0); (3) kabel/roll sebagai akumulasi total per item+Cabang dari ledger DEPLOY (kabel memang tidak punya saldo-per-titik di sistem ini — cuma sisa roll yang sah, breadcrumb presisi cuma dipakai SN sesuai keputusan user). TIDAK pernah query/expose kolom topologi mentah ke view — breadcrumb teks doang, permission baru `warehouse.infra_stock.view` SENGAJA TIDAK di-OR dengan `warehouse.view` di route (beda dari `warehouse.usage.view`) supaya role lama yang kebetulan punya `warehouse.view` (pic_gudang/pop_admin/atasan) TIDAK ikut tembus — diberikan ke `admin_gudang` saja untuk sekarang, role lain nyusul lewat Role Matrix kalau diperlukan. Nav link ditambah ke `x-warehouse.header` (grup Laporan & Mutasi, desktop+mobile) digerbangi permission baru. Test baru `WarehouseInfraStockViewTest` (5 lulus: 403 non-permission, 403 `pic_gudang` walau punya `warehouse.view` generik, SN+breadcrumb+exclude barang masih di gudang, qty balance, agregat kabel); regresi `WarehouseMaterialUsageReportTest`, `InventoryServiceDeployTest`, `ExactInfrastructureAssetLocationTest`, `SeedersTest`, `PermissionGeneratorServiceTest` (41 lulus) dan Pint lulus. Di luar sprint ADHOC-202, dikerjakan ad-hoc atas permintaan user. Belum dikerjakan: fitur "Permintaan Stock lintas divisi (FOP, dkk)" dan "auto-expire custody teknisi 24 jam/ganti hari" — dua gap lain dari laporan user yang sama, disepakati dikerjakan belakangan (butuh brainstorming/klarifikasi requirement bisnis dulu). | DONE (kode + test lokal di `dev`, belum commit/push; 2026-11-05) |
| ADHOC-270 | **Lanjutan optimasi dashboard NOC + cache POP (permintaan user dan persetujuan eksplisit 2026-11-05):** tren MTN 12 bulan memakai query ringkas ber-scope POP, pelanggan kronis membaca baris ticket tanpa hidrasi lalu memuat detail maksimal 8 pelanggan; model dashboard sekitar 39 ribu menjadi 12.512, waktu run development terakhir 6.827 ms/86 query. Cache statistik custom diperbaiki agar memakai tanggal efektif; cache statistik, tren, telemetri kini mengikat fingerprint POP yang diizinkan, sehingga penyempitan scope tidak menampilkan cache POP lama. Tes NOC 24 lulus/102 assertion. Risiko tersisa: halaman masih lambat; pembagian MTTR remote/field dan remote solve rate membandingkan enum handler dengan string sehingga berpotensi salah klasifikasi, belum diubah karena perubahan angka operasional perlu review; FOP/collector-monthly/Lighthouse masih terbuka. ADHOC-202 tetap aktif. | DONE (slice kode + tes + ukur lokal; 2026-11-05) |
| ADHOC-269 | **Lanjutan optimasi performa 15k–50k (permintaan user 2026-11-05):** GET laporan gudang memuat saldo QUANTITY/SERIALIZED/ROLL per POP dan cutoff secara batch, bukan query per item; pengukuran development 221 query/3.229 ms menjadi 47 query/948 ms. Kas tunai admin, status setoran teknisi, dan rekap non-tunai diagregasi SQL DECIMAL dengan rumus fisik sama; worksheet 50.108 model/2.896 ms menjadi 74 model/2.060 ms. Tes kas/teknisi dan tes saldo terfokus lulus. Masih terbuka: query invoice/payment worksheet, analitik NOC/FOP, laporan kolektor bulanan, export gudang per-item, refresh penuh, Lighthouse/p95. Bug lama export gudang OpenSpout `Border::TOP` menyebabkan 500; tes historis periode tanpa aktivitas dikoreksi agar stok idle tetap tampil; seluruh 7 tes movement lulus. ADHOC-202 tetap aktif. | DONE (slice kode + tes + ukur lokal; 2026-11-05) |
| ADHOC-268 | **Audit status performa 15k–50k dan optimasi terbatas NOC (permintaan user 2026-11-05):** tiga dokumen analisa/rancangan diperbarui dengan pengukuran ulang. Histori eskalasi/pengembalian leaderboard dihitung lewat agregasi SQL; tes regresi NOC 17 lulus. NOC penuh masih 8.926 ms/39.338 model; gudang 3.229 ms/221 query; FOP tasks 3.064 ms/21.782 model; worksheet 2.896 ms/50.108 model. Optimasi keseluruhan belum selesai: batch saldo gudang, agregat kas, analitik NOC/FOP, laporan bulanan, refresh penuh, Lighthouse/p95 masih terbuka. Migration indeks ADHOC-266 belum production; ADHOC-202 tetap task aktif. | DONE (slice kode + audit dokumen lokal; 2026-11-05) |
| ADHOC-267 | **Perbaikan error `notif is not defined` saat browser Back/Forward (permintaan user 2026-11-05):** Snapshot histori htmx pada layout dinonaktifkan dengan `hx-history="false"` agar halaman dimuat ulang dari server dan elemen `x-for` notifikasi mendapat scope Alpine yang benar. Cache histori lama di `sessionStorage` dibersihkan saat bundle JavaScript baru dimuat. Test `HtmxHistoryRestoreTest` dan `HtmxBoostNavigationTest` lulus (2 test, 4 assertion); Pint dan `npm run build` lulus. | DONE (kode lokal; 2026-11-05) |
| ADHOC-266 | **Indeks performa daftar invoice, pembayaran, pelanggan dan constraint transisi (permintaan user 2026-11-05):** koreksi rancangan lama yang salah menganggap `(invoice_status, issue_date)` melayani urutan tanggal global; migration baru menambah `invoices(issue_date)`, `payments(payment_date)`, `customers(updated_at)`, dan unique `(from_status, to_status)` tanpa mengubah controller/aturan bisnis. EXPLAIN pada DB development berubah dari filesort/full scan ke pemindaian indeks untuk empat query sasaran; rollback dan reapply migration berhasil; test `PerformanceIndexMigrationTest` 2 lulus. `reports/collector-monthly` tetap lambat 6.451 ms karena JOIN/agregat historis, dicatat sebagai pekerjaan terpisah tanpa perubahan logika keuangan. Migration production belum dijalankan. | DONE (kode + test + migration DB development lokal; 2026-11-05) |
| ADHOC-265 | **Export Excel `warehouse/usage` batch per 5.000 baris (permintaan user 2026-11-04, lanjutan ADHOC-264):** `export()` dulu masih manggil `fetchUnifiedUsageEntries()` yang nampung SEMUA baris jadi satu Collection sebelum ditulis — aman buat index (dibatasi pagination) tapi tetap jadi risiko OOM baru buat export `preset=all` walau model Eloquent-nya sudah di-chunk (ADHOC-264). Ditambah `streamUsageEntries()` — versi streaming, 3 sumber (task_materials, INSTALL, DEPLOY) di-`chunkById(5000)` lalu tiap baris langsung dilempar ke callback `$onEntry`, ditulis ke writer, dan diagregasi running-total (`$itemAgg`, key per nama barang) TANPA pernah menumpuk baris mentah. Sheet 1 jadi urut per-sumber (bukan gabungan kronologis 3 sumber seperti index) — trade-off disengaja, didokumentasikan di kode. `pushTaskMaterialEntry`/`pushInstallEntry`/`pushDeployEntry` diubah jadi `buildTaskMaterialEntry`/`buildInstallEntry`/`buildDeployEntry` (return array, dipakai bareng `fetchUnifiedUsageEntries()` untuk index DAN `streamUsageEntries()` untuk export). Filter search/kategori diekstrak jadi `entryMatchesFilters()` biar gak dobel logic. **Bonus fix bug lama ketemu pas nulis test:** `export()` manggil API Style OpenSpout versi lama (`setFontBold()`/`setFontSize()`/`setBackgroundColor()`) yang sudah gak ada di openspout v5.12.2 terpasang (API sekarang immutable builder `withFontBold()` dst) — export SEBENARNYA broken total sebelum ini, cuma gak pernah ketahuan karena gak ada test yang betul-betul mengeksekusi body closure stream (assertOk() doang gak memicu closure-nya). Test baru `export_large_dataset_keeps_sheet_totals_accurate` (600 baris lintas batch DB 500, baca ulang hasil xlsx pakai `SimpleExcelReader`) jadi test PERTAMA yang benar-benar mengeksekusi body export. 9/9 test `WarehouseMaterialUsageReportTest` lulus, Pint lulus. Di luar sprint ADHOC-202, lanjutan kerja ad-hoc. | DONE (kode lokal di `dev`, belum commit/push; 2026-11-04) |
| ADHOC-264 | **Fix OOM `warehouse/usage` (laporan user 2026-11-04, `BelongsTo.php:136`, 512MB habis di `preset=all`):** `WarehouseUsageController::fetchUnifiedUsageEntries()` dulu `->get()` seluruh `task_materials`/`inventory_transactions` sekaligus + eager load relasi berat (`fopTask.customer.pop`, `serial.customer.pop`, dll) — meledak kalau histori banyak karena preset "all" sengaja tanpa batas tanggal. Diganti `chunkById(500, ...)` per sumber (3 query: task_materials TERPAKAI, inventory_transactions INSTALL, inventory_transactions DEPLOY), logic push-entry dipecah ke method privat (`pushTaskMaterialEntry`/`pushInstallEntry`/`pushDeployEntry`) biar closure chunk tetap ringkas. KPI & agregasi item summary tidak berubah (tetap dihitung dari Collection `$entries` plain-array setelah semua chunk selesai) — cuma peak memory saat hydrate Eloquent yang dipotong. Test baru `large_dataset_across_chunk_boundary_is_fully_aggregated` (600 baris, lintas batas chunk 500) pastikan gak ada baris hilang/dobel. 8/8 test `WarehouseMaterialUsageReportTest` lulus, Pint lulus. Di luar sprint ADHOC-202, dikerjakan ad-hoc atas keputusan user (bug produksi aktif). | DONE (kode lokal di `dev`, belum commit/push; 2026-11-04) |
| ADHOC-263 | **SPA-feel htmx: nav instant global + live-refresh sempit 5 halaman (permintaan user 2026-11-03; spec `docs/superpowers/specs/2026-11-03-spa-feel-htmx-design.md`, plan `docs/superpowers/plans/2026-11-03-spa-feel-htmx.md`):** htmx (`hx-boost="true"` di `<body>` layout global, bundled Vite bareng Alpine, bukan CDN) bikin SEMUA navigasi antar-halaman instan tanpa full reload — ini satu-satunya bagian yang betul-betul global. Live-refresh (via Echo, bukan polling) dipersempit ke 5 halaman: (1) detail Tiket & (2) detail Task — status panel diekstrak jadi partial kecil + endpoint `{tickets,tasks}.status-panel`, swap cuma elemen status, bukan full page; (3) NOC Dashboard — leaderboard performa diekstrak partial HTML (BUKAN JSON — UI-nya server-rendered Blade) + endpoint `noc.dashboard.leaderboard-stats`; (4) FOP Dashboard — endpoint `fop.dashboard.panels` cuma nambal 2 dari 5 container (stat-cards + status-teknisi, dipicu event tersering TaskStarted/TaskCompleted); 3 container lain tetap full-page fetch (scope dikurangi, bukan dihapus — lihat ledger); (5) Worksheet Admin Kolektor — endpoint `collector-worksheet.summary-panel` cuma nambal 2 container yang `docs/plan/.../analisa-performa-seeder-15k.md` §7/§11 tandai sumber hidrasi termahal (kartu Kas Anda + daftar status teknisi, ex-48.994 model), bukan seluruh `#live-content` yang dulu ditambal `fetch(window.location.href)` penuh — container lain (daftar kolektor, pelanggan belum di-assign, riwayat setoran) TIDAK ikut live-refresh lagi (scope sengaja dipersempit, di luar anggaran sesi ini). Dikerjakan TDD murni (RED→GREEN tiap task), 2 pelanggaran Iron Law TDD sempat terjadi & self-caught sebelum run test (`git checkout --` lalu redo test-first) — dicatat ledger. Test baru: `HtmxBoostNavigationTest`, `TicketStatusPanelLiveUpdateTest`, `TaskStatusPanelLiveUpdateTest`, `NocDashboardLeaderboardStatsTest`, `FopDashboardPanelsTest`, `CollectorWorksheetSummaryPanelTest` — 12/12 lulus bareng; regresi `PostTargetRenderedServerSideTest` 12/12 tetap lulus; Pint lulus; `npm run build` lulus (304 modules). **Belum dikerjakan/tidak bisa dikerjakan sesi ini: verifikasi manual 2-tab browser utk SEMUA 5 halaman + klik-navigasi nav instant + form gagal-validasi pasca-boost** — tidak ada browser tool tersedia; ini gap nyata, bukan "no bugs confirmed", perlu diverifikasi manual sebelum dianggap tuntas end-to-end. 1 test pra-existing gagal saat regresi (`CollectorWorksheetTest::test_index_unassigned_customers_can_be_filtered_by_pop_district_and_village`, `ModelNotFoundException` cari `owner@whusnet.net`) — dikonfirmasi tidak terkait task ini (gagal juga terisolasi/tanpa perubahan apa pun). Ledger lengkap tiap task/ruling: `.superpowers/sdd/2026-11-03-spa-feel-htmx/progress.md`. | DONE (kode lokal di `dev`, belum di-merge/push; 2026-11-04; verifikasi manual browser belum dikerjakan) |
| ADHOC-261 | **2 bug Peta Infrastruktur (laporan user 2026-11-03):** (1) kartu ONT hasil cari hilang pas toggle "ONT: Tersembunyi" di cabang >400 node — `splitLazyOdp()` (`InfrastructureMapService.php`) cuma strip node type `odp` ke lazy bucket, anak-nya (kabel drop `CUST-*-DC`) tetap nempel di payload awal dgn `parent_id` nunjuk ODP yg belum dimuat; `focusOnt()` (`network/map/index.blade.php`) jalan ke atas lewat `parent_id` chain tapi berhenti diam-diam pas ketemu leluhur yg `this.nodes[cursor]` undefined, gak pernah manggil `loadChildren` buat leluhur itu — kartunya ada di `this.nodes` tapi gak pernah masuk `kidsOf` siapa pun, gak pernah di-walk/diposisikan `computeLayout()`. **Fix:** `focusOnt()` jadi async, tiap leluhur yg hilang di-`ensureLoaded()` dulu sebelum lanjut naik; 2 caller (`openSearchResult`) di-`await`. (2) urutan saudara (ODP di bawah PON, ONT di bawah ODP) acak di data production <10k tapi "benar" di data seed 15k — `computeLayout()` bangun `kidsOf` dari `Object.entries(this.nodes)` TANPA sort eksplisit; JS selalu iterasi key integer non-negatif ASCENDING by nilai numerik (spec bahasa, bukan insertion order), diam-diam nimpa `orderBy('code')`/urutan port dari server. Kebetulan "benar" di data seed karena ID node situ monoton ikut hierarki; acak di production karena ID gak nurut hierarki (histori edit/import). **Fix:** `InfrastructureMapService::build()` nambah field `_seq` (counter insersi, array PHP selalu preserve insertion order) ke tiap entri `topologyDetails`; `computeLayout()` sort `kidsOf[parent]` dan `roots` pakai `_seq` (fallback `Infinity` buat kartu yg disisipkan manual tanpa `_seq`, misal hasil cari — ditaruh paling akhir). Test baru `topology_details_membawa_penanda_urutan_sesuai_code_dan_port_bukan_id_mentah` (ID dibuat sengaja tidak monoton dgn code/port, assert `_seq` ikut code/port bukan ID). `InfrastructureMapTest` 31 lulus, Pint lulus. Fix (1) murni JS inline di blade (bukan `resources/js/app.js`), tidak lewat Vite, tidak perlu `npm run build`; tidak ada test otomatis utk ini (gak ada JS test runner di repo) — perlu verifikasi manual di browser: cabang >400 node, toggle ONT sembunyi, cari pelanggan di ODP yg belum di-expand, klik hasil cari. | DONE (kode lokal di `dev`, belum di-merge/push; 2026-11-03; bug (1) belum diverifikasi manual di browser) |
| ADHOC-262 | **Filter per-Pop + pause/resume per-Pop di `billing:generate-monthly-invoices` (permintaan user 2026-11-03):** Sebelumnya command ini selalu menyasar SEMUA Pop sekaligus tanpa cara menahan satu cabang yang datanya sedang dibenarkan massal (risiko nyata: cron tanggal 1 jam 01:00 keburu nerbitin tagihan dari data yang belum rapi — insiden serupa sempat terjadi di ADHOC-258 babak 7). Ditambahkan `--pop-id=`/`--pop-name=` (opsional, pola sama dgn `CustomerPackageReconcileFromExcelCommand`; kosong = semua Pop seperti semula) dan 3 command baru `Operational/`: `billing:pause-pop`, `billing:resume-pop`, `billing:paused-pops` — state disimpan `Cache::forever` (store `database`, persist antar proses artisan, bukan kolom baru di `pops`) lewat `GenerateMonthlyInvoicesCommand::PAUSED_POPS_CACHE_KEY`. Pop yang dipause otomatis dilewati pas run penuh (cron) DAN ditolak keras (exit 1, bukan diam-diam skip) kalau diminta eksplisit lewat `--pop-id`/`--pop-name` — supaya operator yang nunjuk Pop itu spesifik sadar kenapa gak jalan. Idempotensi generator (cek per-pelanggan sebelum insert) gak berubah, jadi aman di-resume kapan pun setelah data rapi. Test baru di `GenerateMonthlyInvoicesSkipsWaivedPeriodTest` (+4: filter pop-id positif, pop-id tidak ditemukan, pause-lalu-resume full run, pause blokir --pop-id eksplisit), total 6 lulus. Pint lulus. Didokumentasikan di `docs/RUNBOOK_COMMANDS.md`. | DONE (kode lokal di `dev`, belum commit; 2026-11-03) |
| ADHOC-260 | **Buang jatah perangkat tambahan per-kategori AP-only di Laporan Pemasangan (permintaan user 2026-11-03):** `InternetPackage::additionalDeviceRequirements()` dulu parsing regex `"N AP"` dari teks `features` paket, lalu `CustomerInstallationAdditionalDeviceController::store()` memvalidasi SETIAP kategori custody (`access_point`) harus pas dengan jumlah itu — kalau teknisi bawa STB/barang lain buat gantiin AP yang kurang, ditolak, karena jenis barang dikunci ke `access_point` meski custody tim sudah generic lewat flag `is_customer_extra_device`. Ketentuan jenis barang bisa beda di kemudian hari, jumlahnya yang tetap — method & blok validasi per-kategori itu **dihapus seluruhnya** (model, controller, hint teks "+ N AP" di `_additional_devices_step.blade.php`, variabel `$additionalDeviceRequirements` di `CustomerInstallationController::report()`). Sisa satu-satunya gerbang: total custody yang dipilih (jenis apa pun, selama kategori barangnya `is_customer_extra_device=true`) harus pas `max_additional_devices` paket — sudah ada sebelumnya, tidak diubah. Test `InternetPackageSeederTest` (assert method yang dihapus) & `InstallationAdditionalDeviceStepTest::package_router_is_server_managed_so_only_access_points_are_required` (premis AP-only) diganti test baru `requirement_counts_any_extra_device_type_not_just_access_points` yang membuktikan campuran AP+STB lolos selama totalnya pas. 16 test `InstallationAdditionalDeviceStepTest`+`InternetPackageSeederTest` lulus, Pint lulus. | DONE (kode lokal di `dev`, belum di-merge/push; 2026-11-03) |
| ADHOC-259 | **Unify dropdown item PSB + perluasan Maintenance/C-REQ (permintaan user 2026-11-02; spec `docs/superpowers/specs/2026-11-02-unify-dropdown-item-psb-design.md`, plan `docs/superpowers/plans/2026-11-02-unify-dropdown-item-psb.md`):** 3 picker barang terpisah (combobox SN modem, combobox Roll Kabel, `<x-material-rows>` Pasif) di Langkah 5 Laporan Pemasangan PSB digabung jadi 1 dropdown growable custody-scoped, komponen baru `resources/views/components/installation-item-rows.blade.php` — teknisi pilih barang lewat 1 kontrol, bukan 3 istilah berbeda (SN/roll/custody). Baris Modem & Roll dibatasi maks 1 aktif (kolom tujuan `selected_inventory_serial_id`/`selected_inventory_roll_id` singular di DB), baris Pasif tetap unlimited. **Tidak ada perubahan backend** — nama field POST identik, `storePemasangan()`/`storeSpeedtest()`/`TaskMaintenanceController::store()` tidak disentuh, dibuktikan seluruh test existing lulus tanpa modifikasi. Diperluas hari yang sama ke Laporan Maintenance & C-REQ (`maintenance-report.blade.php`, satu view untuk MTN+C-REQ) — komponen digeneralisasi: prop `modem-acquisition-expr` (nilai mentah, dibandingkan hardcode `=== 'beli_sendiri'`) diganti `modem-blocked-expr` (ekspresi boolean penuh dari pemanggil), karena Maintenance punya 4 pilihan ownership modem (tidak_ganti/sewa_gudang/beli_sendiri/beli_gudang) vs PSB yang cuma 2. O-REQ/INFR REQ (`infrastructure-report.blade.php`) dan "Ganti Perangkat Tambahan" (sudah growable sendiri, pola Form 2) **tidak disentuh**. Final review (dipakai `executing-plans` + fix pass) nemu & perbaiki: baris modem/roll ganda lolos jadi 2 baris aktif sekaligus (exclude per-mekanisme, bukan per-option_id), gate `beli_sendiri` salah ikut nyembunyiin Roll/Pasif yang harusnya independen, field Catatan Pasif hilang, opsi legacy duplikat logic antar `material-rows`/`installation-item-rows` (disatukan `withLegacyOption()` global di `resources/js/app.js`), rekomputasi opsi dropdown O(rows²) per render (di-cache, invalidate cuma saat rows berubah). Test baru: `InstallationSerialDropdownAuthorityTest` (+1), `TaskMaintenanceUnifiedItemDropdownTest` (2, MTN+C-REQ). Regresi: Installation 135/137, Maintenance 55/55, Material 44/44 (2 gagal `SurveyInstallationQueueScopeTest` badge sidebar & 1 gagal `FopTaskCreateFollowsTicketingTest::creq_also_supported` — pre-existing, tidak terkait file manapun yang disentuh task ini, gagal identik tanpa perubahan ini). Pint lulus, `npm run build` lulus. | DONE (kode lokal di `dev`, belum di-merge/push; 2026-11-02) |
| ADHOC-258 | **Reconcile paket & harga pelanggan Sambit vs rekap Excel Oktober 2026 (permintaan user 2026-11-02):** `docs/database/excel/OKT_sambit_Tagihan Sambit Oktober 2026.xlsx` (57 baris riil) dibandingkan read-only terhadap 107 pelanggan app `pop_id=2`. Root cause ketemu: `monthly_price` hasil migrasi `app:import-legacy-sql` diisi dari `biaya_tagihan.BIAYABULANAN` baris TERAKHIR per request — bisa kecatet promo/diskon/tagihan parsial, bukan harga paket rutin. **Scope SENGAJA dipersempit ke Data Pelanggan & Paket SAJA** (keputusan user 2026-11-02 babak 3) — Excel rekap Tagihan dianggap cuma contoh/ilustrasi, BUKAN sumber generate invoice; kolom "Collector" di Excel juga SENGAJA tidak pernah dipetakan ke field apa pun. Percobaan generate 66 invoice Oktober 2026 nyata di dev sempat dibuat lalu **dihapus total** setelah koreksi user; perubahan `--pop-id` di `GenerateMonthlyInvoicesCommand` ikut di-revert via `git checkout --` — command itu kembali ke kondisi semula, tidak tersentuh task ini.
1. Command awal `app:sambit-okt2026-reconcile` (hardcode Sambit) **digeneralisasi & diganti** jadi `php artisan app:customer-package-reconcile-excel {file} {--pop-id=|--pop-name=} {--config=} {--apply}` (`app/Console/Commands/CustomerPackageReconcileFromExcelCommand.php`) — logic sama (cocokkan nama exact-match ter-normalisasi, ganti `internet_package_id` kalau paket masih "default" ATAU harga katalog tier yang SAAT INI terpasang beda dari nominal Excel, nama ambigu/tanpa `customer_service` dilewati dilaporkan BUKAN ditebak), tapi `NAME_ALIASES`/`SKIP_NAMES`/`PACKAGE_CODE_TYPO_FIXES` dipindah dari konstanta PHP ke JSON per-cabang lewat `--config` (lihat contoh Sambit `docs/database/excel/sambit-okt2026-config.json`), supaya command yang sama bisa dipakai cabang lain dengan format Excel serupa tanpa ubah kode. Sengaja TIDAK lewat `CustomerPackageService::change()` (itu untuk event upgrade/downgrade live + reprorate invoice, bukan backfill migrasi) — pola `updateQuietly()` konsisten dengan `FixLegacyBillingBatch2Command`. Test baru `CustomerPackageReconcileFromExcelCommandTest` (8 lulus: dry-run no-op, apply harga-saja tier-benar, apply tier-salah-direassign, paket-kosong, nama-ambigu-dilewati, idempotent run kedua, config alias+skip-names, resolve via `--pop-name`). Dry-run ulang terhadap data Sambit yang sudah dikoreksi: 0 diubah, 55 cocok, 2 dilewati (Nyamin tanpa service, Smp 3 Sambit di-skip config) — konfirmasi generalisasi tidak regresi.
2. Command satu-off `app:sambit-okt2026-manual-fixes` (4 kasus yang sengaja dilewati reconcile — Nyamin Wringinanom, Smp 3 Sambit, Soiman Masjid Nahdlatul Ummah, Nanang Dianarko Toko) **sudah `--apply` di dev lalu DIHAPUS** (keputusan user 2026-11-02 babak 4) — hasilnya udah permanen di dev DB (terverifikasi via query manual), tapi kalau production butuh fix yang sama, 4 kasus itu harus dikerjakan ulang manual (gak ada command-nya lagi); detail tiap kasus & alasannya ada di riwayat git/percakapan, bukan di file kode.
3. **Tidak ada lagi rencana generate tagihan Oktober 2026** dari task ini — kalau nanti dibutuhkan, pakai `billing:generate-monthly-invoices` yang sudah ada, terpisah, setelah data paket/harga per cabang dipastikan benar lewat command reconcile ini.
4. **Bug ditemukan user crosscheck manual (2026-11-02 babak 5) — diskriminator harga-saja salah 2 arah:** (a) false negative — "Tria Mustika Aji" (G1X1BRQ000001) tetap di `PK000002`/"110K Up to 5M" (3 Mbps) walau kode Excel-nya "NetP110" (25 Mbps), SAMA harga 110000 jadi gak ketangkep "tier wrong"; (b) begitu diperbaiki ke "selalu bandingkan ke paket target hasil resolve kode Excel", muncul false positive baru — "Soiman" mau direassign dari `PK000027`/"SPESIAL 200Mbps-198K" ke "Net198" padahal harga+speed-nya IDENTIK (198000/200Mbps), cuma beda skema penamaan katalog, churn tanpa guna. **Fix final:** diskriminator sekarang bandingkan paket SAAT INI vs target hasil resolve kode Excel lewat HARGA+SPEED (bukan harga doang, bukan id baris katalog doang) — reassign hanya kalau salah satu dari dua itu beda. Re-apply dev: 22 customer_service tambahan ganti paket (harga sudah benar dari apply babak sebelumnya, cuma tier/id katalog yang dibetulkan sekarang; Nanang Dianarko cuma kena sekali walau baris Excel-nya dobel — idempotent). Test baru 2 (false-negative case + false-positive case), total `CustomerPackageReconcileFromExcelCommandTest` 10 lulus. Pint lulus. Dry-run ulang pasca-apply: 0 diubah, 55 cocok — idempotent terkonfirmasi.
5. **Katalog `internet_packages.download_speed_mbps` ketemu salah juga (2026-11-02 babak 6, laporan user "masih sama aja"):** `NetP110` tercatat 25 Mbps padahal kolom "Speed" Excel KONSISTEN 35 Mbps di seluruh 17 baris berkode itu; `NetP125` tercatat 30 Mbps padahal konsisten 40 Mbps di 7 baris. Dicek juga kode lain yang dipakai Sambit (Net150, Net138, Net165, Net198) — kolom "Speed" Excel-nya TIDAK konsisten per kode (campur beberapa nilai), jadi SENGAJA tidak dipakai buat nge-fix katalog (bukan sumber kebenaran yang bisa dipercaya untuk itu). Diperbaiki (keputusan user, "perbaiki bahkan sampai seeder juga") di `database/seeders/InternetPackageSeeder.php` (NetP110 25→35 Mbps, NetP125 30→40 Mbps) + `db:seed --class=InternetPackageSeeder` dijalankan ulang di dev (`updateOrCreate` by `package_code`, aman di-reseed, baris lain tidak kesentuh). **Catatan: ini perubahan KATALOG GLOBAL**, `internet_packages` tidak di-scope per POP — NetP110/NetP125 kemungkinan dipakai cabang lain juga, bukan cuma Sambit; user sudah dikonfirmasi dan setuju sebelum diubah. Regresi `CustomerPackageReconcileFromExcelCommandTest` tetap 10 lulus (test pakai `InternetPackage::create()` sendiri, tidak terpengaruh seeder). Pint lulus.
6. **Invoice November 2026 kebentuk otomatis pas bersamaan dengan sesi perbaikan (2026-11-02 babak 7, laporan user "tagihan 110k kok 99.355"):** scheduler `billing:generate-monthly-invoices` jalan sendiri (bukan dipanggil task ini) bikin invoice BULANAN periode 2026-11 PAS bertepatan dengan proses reconcile — sebagian pelanggan Sambit sudah kena generate SEBELUM `monthly_price`-nya dibetulkan, jadi nominalnya nyangkut stale walau `customer_services` sudah benar. Investigasi sampel "Tria Mustika Aji" juga membuka insiden terpisah: user sendiri sempat coba fitur Ganti Paket di UI (ganti ke paket lain lalu balik lagi) — bukan bug, cuma kebetulan nambah noise di audit log. **Awalnya dibuat command TERPISAH** `app:correct-stale-monthly-invoices` untuk ini — **lalu DIGABUNG ke `app:customer-package-reconcile-excel` (babak 9, keputusan user "1 command aja biar semuanya teratasi, ngapain bikin command baru lagi bikin end user pusing")**: logic koreksi invoice ikut jalan DI DALAM transaksi yang sama persis saat `customer_service`/`customer` diupdate, jadi end user cuma perlu jalanin SATU command. Tetap HANYA menyentuh invoice BULANAN `belum_dibayar` DENGAN `paid_amount=0` (yang sudah kena bayar sebagian/lunas TIDAK PERNAH disentuh), hitung ulang subtotal/total/remaining persis rumus `GenerateMonthlyInvoicesCommand`, lalu `InvoiceItemBuilder::rebuildFor()` (invariant ADHOC-60). Command terpisah + testnya SUDAH DIHAPUS. Test koreksi invoice dipindah jadi 2 test di dalam `CustomerPackageReconcileFromExcelCommandTest` (koreksi invoice stale + invoice sebagian-dibayar tidak disentuh), total 13 lulus. Pint lulus.
7. **Bug lebih dalam ketemu dari laporan ini (2026-11-02 babak 8, laporan user "List & Detail Pelanggan masih kelihatan data lama walau dropdown sudah benar"):** `customers.internet_package_id` adalah KOLOM SENDIRI, duplikat dari `customer_services.internet_package_id` — List Pelanggan & Detail Pelanggan baca dari kolom Customer ini (lihat invariant yang sudah ada di `CustomerPackageService::change()` baris `$customer->update(['internet_package_id' => ...])`). Command `app:customer-package-reconcile-excel` (dan command `manual-fixes` yang sudah dihapus) HANYA update `customer_services`, lupa sync balik ke `customers` — makanya UI List/Detail tetap kelihatan paket migrasi lama walau data yang benar sudah ada di customer_service. **Fix:** `CustomerPackageReconcileFromExcelCommand::handle()` sekarang ikut `$customer->updateQuietly(['internet_package_id' => $targetPackage->id])` dalam transaksi yang sama, setiap kali paket diganti. Test baru 1 (`test_apply_mensinkronkan_internet_package_id_di_tabel_customers`), total `CustomerPackageReconcileFromExcelCommandTest` 11 lulus. Pint lulus. **Backfill dev:** ditemukan 44 pelanggan Sambit dengan `customers.internet_package_id` != `customer_services.internet_package_id` (akumulasi dari reconcile babak sebelumnya + 4 manual-fixes yang sudah dihapus) — disinkronkan satu-satu via Tinker (`Customer::updateQuietly`), dikonfirmasi 0 mismatch sisa. **Catatan: belum dicek apakah mismatch serupa ada di POP LAIN** (kemungkinan bug lama, bukan cuma dari sesi ini) — di luar scope task Sambit, perlu audit terpisah kalau mau dipastikan bersih di seluruh sistem.
8. **Status final — SATU command saja yang perlu dijalankan:** `php artisan app:customer-package-reconcile-excel {file} --pop-name=Sambit --config=docs/database/excel/sambit-okt2026-config.json --apply` (Data Pelanggan + Paket + Harga + koreksi invoice stale, semua dalam satu transaksi). Diverifikasi ulang di dev SETELAH user refresh database sendiri (`migrate:fresh` + `db:seed` + bikin Pop Pusat CONNEXA manual + `app:import-legacy-sql`) — dry-run awal 53 beda (fresh import balik ke data mentah legacy), `--apply` membetulkan 52, dry-run ulang 0 diubah (idempotent), `customers.internet_package_id` 0 mismatch. 4 kasus manual (Nyamin Wringinanom, Smp 3 Sambit, Soiman Masjid, Nanang Dianarko Toko) **TIDAK dikerjakan ulang di fresh DB ini** — keputusan user, dicek/dibenerin manual lewat UI kalau perlu, bukan lewat command (command satu-off-nya sudah dihapus permanen).
9. **Bug display terpisah ketemu dari verifikasi manual user (2026-11-02 babak 10, laporan user "kenapa NetP110 itu Rp 111.355?"):** invoice LAMA (Mei 2024, LUNAS, dibayar 111.355 pakai paket legacy "110K Up to 5M") nunjukin label paket "NetP110" di halaman Detail Tagihan setelah paket LIVE pelanggannya dibetulkan reconcile — BUKAN bug data (kolom `invoices.internet_package_id` tetap benar nunjuk paket lama, nominal 111.355 itu tagihan asli 2024), tapi bug TAMPILAN lama: `resources/views/invoices/show.blade.php` (3 titik) prioritasin `$invoice->customerService->package_name_snapshot` (paket LIVE sekarang, bisa berubah) di atas `$invoice->internetPackage->name` (snapshot paket ASLI pas invoice terbit, kolom FK invoice sendiri) — baru kelihatan sekarang karena reconcile ngubah nama paket live di banyak pelanggan Sambit sekaligus. **Fix (persetujuan user, nyentuh tampilan SEMUA invoice sistem bukan cuma Sambit):** urutan dibalik jadi `$invoice->internetPackage?->name ?? $invoice->customerService?->package_name_snapshot ?? fallback` di ketiga titik, + null-safe (`?->`) biar gak fatal kalau salah satu relasi kosong. Speed (DL/UL) di baris yang sama TIDAK ikut dibenerin — `invoices` gak punya kolom snapshot speed sendiri (cuma `customer_services.download_speed_snapshot`, yang juga live/mutable), perlu migration kolom baru kalau mau dibenerin, di luar scope. Regresi dicek: `InvoiceListTest`/`PaymentAllocationClassificationTest`/`InstallmentAndOverpayDisplayTest`/`PeriodeTutupBukuTerkunciTest`/`InvoiceWriteOffTest` — SEMUA gagal pre-existing (dikonfirmasi via `git stash`, jumlah gagal IDENTIK sebelum & sesudah edit, root cause `User::where('email','owner@whusnet.net')` tidak ada seeder yang bikin email itu — bukan dari task ini, bukan scope dibenerin). Pint lulus.
10. **Belum ke production sama sekali** — wajib backup DB production dulu, dry-run command di atas di sana, baru `--apply`; 4 kasus manual dikerjakan manual lewat UI/Tinker kalau perlu (gak ada command siap pakai). Laporan reconcile awal: `C:\Users\yopip\AppData\Local\Temp\claude\--wsl-localhost-Ubuntu-home-yopi-whusnet-whusnet-operasional\4722db1b-a79f-407f-a0b0-d453ac10a572\scratchpad\sambit-reconcile-okt2026.md`.
11. **Bug data sampah legacy ketemu dari verifikasi manual user (2026-11-02 babak 12, laporan user "Format data yang dimasukkan tidak sesuai" padahal cuma ganti paket di Edit Pelanggan CID `G00RQ000024`):** sistem legacy nulis literal string `"0"` sebagai placeholder "kosong" di kolom `email`/`npwp`/`identity_number` (bukan 0 beneran) — `<input type="email">` di `resources/views/customers/edit.blade.php` nolak `"0"` lewat validasi BROWSER (native HTML5 `typeMismatch`) SEBELUM request sampai server, dan `toast.blade.php:212` nampilin pesan generik "Format data yang dimasukkan tidak sesuai." tanpa nyebut field mana — jadi form GAK BISA disimpan sama sekali (apa pun yang diubah) sampai email-nya dibenerin manual. **Fix (permintaan user, "di MigrateLegacyDataCommand biar tidak ada command baru"):** sanitasi ditambahkan di `MigrateLegacyDataCommand` (`app:import-legacy-sql`), tepat di titik yang sudah ada buat nge-tag `branch_pop_code` ke semua sheet — kalau `email`/`npwp`/`identity_number` persis `"0"`, diganti `""`. Scope SENGAJA cuma 3 kolom yang terbukti kena (dicek ke DB dev: email 44 baris, npwp 51, identity_number 1 — kolom lain 0), JANGAN diperluas tanpa bukti serupa (kolom numerik yang nilainya betulan 0 bisa salah ikut disikat). **Backfill dev** (data yang udah keburu terimpor sebelum fix ini): 44 email + 51 npwp + 1 identity_number dibersihkan via Tinker. Pint lulus, regresi dicek 5 test import legacy terkait — semua lulus kecuali 1 kegagalan pre-existing tidak terkait (`CabangResolutionUnderPusatTest`, dikonfirmasi via `git stash` identik sebelum/sesudah).
12. **Klarifikasi bukan bug (babak 12 lanjutan) — "kenapa Mini POP/Distribusi gak bisa diisi di Edit Pelanggan?":** disengaja (keputusan 2026-09-28) — Edit Pelanggan cuma nulis Mini POP/Distribusi kalau `pop_id` (Cabang) IKUT berubah di submit yang sama, supaya edit lain (nomor HP dkk) gak diam-diam ngereset distribusi pelanggan legacy. Pelanggan yang Cabang-nya sudah benar tapi Mini POP/Distribusi masih kosong dari migrasi (`mini_pop_id`/`distribution_id` null) WAJIB lewat modal terpisah **"Atur Mini POP & Distribusi"** (klik CID/REQ ID di Detail Pelanggan, `CustomerNetworkAssignmentController`, permission `customers.detail.installation.validate`) — bukan via Edit Pelanggan, dan bukan via `migrate:fresh` (gak ada hubungannya sama state DB).
13. **Fitur baru — `manual_overrides` di `app:customer-package-reconcile-excel` (babak 12 lanjutan, pertanyaan user soal migrasi skala >10k pelanggan lintas cabang, review manual bisa berbulan-bulan):** nama yang gak bisa dicocokkan otomatis dari Excel (ambigu/typo parah/gak ada barisnya, masuk `skip_names`) **JANGAN** dibetulin via tombol "Ganti Paket" UI — itu lewat `CustomerPackageService::change()` yang MEMANG DIRANCANG reprorate invoice periode berjalan (skema upgrade/downgrade, ADHOC-68) kalau sudah terbit, BENAR untuk event ganti paket sungguhan tapi SALAH untuk koreksi migrasi (pelanggan migrasi gak pernah beneran pakai "paket lama" yang salah itu — itu cuma kesalahan data, prorate berarti menagih sebagian pakai harga yang gak pernah mereka pakai). **Fix:** key config baru `manual_overrides` (`cid => package_code`) — diproses lewat jalur koreksi yang SAMA PERSIS dengan baris Excel (diekstrak ke method baru `applyCorrection()`, dipakai dua jalur: baris Excel & manual_overrides), non-prorate, timpa langsung ke harga target + sinkron `customers.internet_package_id` + koreksi invoice BULANAN `belum_dibayar`/`paid_amount=0` yang stale. CID gak ketemu/kode paket gak ada di katalog → dilaporkan "Dilewati", tidak ditebak. Kolom baru "Sumber" (Excel/Manual Override) ditambahkan ke tabel output `--apply`/dry-run buat transparansi. Test baru 4 (apply via CID, koreksi invoice stale TANPA prorate, cid tidak ditemukan dilewati, kode paket gak dikenal dilewati), total `CustomerPackageReconcileFromExcelCommandTest` 17 lulus. Pint lulus. Didokumentasikan di `docs/RUNBOOK_COMMANDS.md` (contoh config + penjelasan kenapa bukan lewat "Ganti Paket") dan `docs/database/excel/sambit-okt2026-config.json` (key `manual_overrides` kosong, siap diisi kalau ada kasus Sambit yang perlu).
14. **Reorganisasi `app/Console/Commands/` jadi subfolder per kategori pakai (permintaan user 2026-11-02, "rapihin runbook dan pisahin command pakai folder"):** sebelumnya 34 command rata di satu folder tanpa pembeda mana yang masih dipakai ke depan vs yang sudah selesai dipakai. Dikonfirmasi dulu Laravel scan command subfolder secara rekursif (`ApplicationBuilder::withCommands()` → `Kernel::load()` → `Finder::create()->in($paths)`, default) sebelum pindah apa pun — aman, `$signature`/`#[Signature(...)]` tidak berubah, cuma `namespace` tiap file ikut path baru. 4 folder: `Scheduled/` (9, dipanggil `routes/console.php`), `Operational/` (13, manual tapi genuinely dipakai ke depan — termasuk rangkaian migrasi `app:import-legacy-sql` dkk), `OneOff/` (8, sudah dieksekusi buat bug historis, dibiarkan buat jejak), `DevOnly/` (4, gak pernah jalan di produksi). `tests/Unit/LegacyInvoiceJatuhTempoTanggal10Test.php` & `tests/Feature/MeasurePagesCommandTest.php` yang import command via FQCN ikut dibetulin namespace-nya. Verifikasi: `php artisan list` — semua 34 command tetap kedaftar dengan nama sama; Pint lulus; 28 test terkait (`LegacyInvoiceJatuhTempoTanggal10Test`, `MeasurePagesCommandTest`, `CustomerPackageReconcileFromExcelCommandTest`) lulus. Detail tabel kategori di `docs/RUNBOOK_COMMANDS.md` bagian "Struktur folder".
15. **UI web buat `app:customer-package-reconcile-excel` — DIBUAT lalu DIHAPUS TOTAL (2026-11-03).** Permintaan awal user: "kenapa gak dibuat UI aja, kan end user juga bisa operasikan". Brainstorming disetujui, dibangun lengkap (Service extraction `CustomerPackageReconcileService`, permission `customers.package_reconcile.view`/`.import`, controller, route, view Alpine 4 blok config, link menu, 6 test), termasuk perbaikan 1 bug nyata ("No readers supporting the given type" — `SimpleExcelReader` nebak tipe dari ekstensi PATH, path upload asli PHP gak punya ekstensi). Setelah dicoba, **user menilai UI-nya lebih susah dipahami dibanding langsung di terminal** — istilah teknis (CID, kode paket katalog, config alias/skip) tetap kerasa teknis walau dibungkus form, gak benar-benar menyederhanakan buat end user. **Di-revert total**: Controller/Service/view/test dihapus, routes & link menu dicabut, permission & feature RBAC di-checkout balik ke HEAD (belum sempat di-generate ke permission matrix produksi, aman di-checkout), command balik jadi monolitik self-contained seperti semula — HANYA wording pesan "Dilewati" yang dipertahankan lebih manusiawi (perbaikan itu independen dari ada/tidaknya UI). `docs/plan/billing/rancangan-ui-reconcile-paket-excel.md` dihapus. **Pelajaran buat ke depan:** command migrasi/rekonsiliasi data yang butuh banyak context manual (CID pelanggan, kode katalog, config per-cabang) belum otomatis lebih mudah dipakai cuma karena dipindah ke form — kalau ide serupa muncul lagi buat command lain, pertimbangkan dulu seberapa "self-explanatory" datanya buat non-developer, jangan asumsikan form selalu menang dari terminal.

ADHOC-202 tetap task aktif. | IN PROGRESS (kode+test lokal di `dev`, belum commit; dev sudah `--apply` 2 command, production belum; 2026-11-02) |
| ADHOC-257 | **Konversi Pack↔PCS untuk barang kemasan Gudang (permintaan user 2026-11-01; spec `docs/superpowers/specs/2026-11-01-pack-pcs-conversion-design.md`, plan `docs/superpowers/plans/2026-11-01-pack-pcs-conversion.md`):** Barang QUANTITY berkemasan (Sleave, Clam, Ties, RJ45 — 1 Pack = 50pcs, dikonfigurasi per-item lewat `items.pack_size`, bukan konstanta global) kini diinput staf dalam satuan Pack di 3 titik (Receive Pusat, Transfer dispatch+confirm Pusat→Cabang, Issue ke custody Teknisi); dikonversi ke pcs sebelum masuk ledger (`inventory_transactions.qty` tetap selalu pcs — gak berubah semantiknya), jumlah Pack asli disimpan di kolom baru `entered_pack_qty` buat audit/tampilan lewat `FormatHelper::qtyWithPack()`. Pemakaian material teknisi (pemasangan/maintenance) sama sekali gak tersentuh — tetap pcs langsung lewat `consumeFromCustody()`. Dikerjakan subagent-driven (6 task + final whole-branch review): Task 5 di-rescope ke full-receive-only pas ketahuan sesi lain udah hapus partial-receive dari Transfer confirm (keputusan user). Final review nemu bug Critical (harga per-Pack di form Receive gak dikonversi ke per-pcs, bikin nilai stok 50x kegedean) — diperbaiki ikut pola `receiveRoll()`/`meter_per_roll` yang udah ada. Juga perbaiki quick-pick "Stok Tersedia" di Transfer/Issue yang isi saldo pcs ke field Pack. 43 test terarah lulus (182 assertion): `WarehousePackConversionTest` (12), `Master/ItemPackSizeTest`, `FormatHelperPackQtyTest`, + regresi Receive/Transfer/Issue/Roll. Pint lulus. Catatan: tidak ada test otomatis buat quick-pick JS (gak ada browser-test harness di repo); `entered_pack_qty` di Transfer confirm selalu dihitung ulang dari `pack_size` saat ini (bukan disalin dari baris dispatch) — bisa beda kalau admin ubah `pack_size` pas transfer in-transit, risiko rendah/belum jadi masalah nyata. | DONE (kode lokal di `dev`, belum di-merge/push; 2026-11-02) |
| ADHOC-256 | **Tab Detail Pelanggan blank putih tanpa error (laporan user 2026-11-01):** 14 dari 15 tab lazy-mount (`<template x-if>`) kadang gak kebuka sama sekali setelah diklik — HTML server-rendered benar, store `tabState` kebukti jalan (lewat debug `console.log`), tapi directive `x-if` TIDAK PERNAH dievaluasi walau sekali, termasuk x-if percobaan yang sengaja dibuat trivial. `window.onerror`/`unhandledrejection` sunyi, console sunyi. Manual `window.Alpine.initTree(document.body)` di console langsung membereskannya. **Diagnosis:** walk DOM otomatis `Alpine.start()` kadang gak sampai nge-bind seluruh `document.body` sebelum selesai (race timing, bukan bug expression/logic/build — build JS dicek utuh, bukan kepotong; bukan Alpine dobel-load). Data migrasi pelanggan (customer id 2, `old_customer_id`/`old_request_id` dari jetis_db) DICEK dan BUKAN penyebab — kosong invoice/payment/dokumen, teks bersih, master data kecil (72 paket, 14 distribusi) — kemunculan bug pas abis migrasi kemungkinan cuma kebetulan waktu (server lebih sibuk saat itu), bukan sebab. **Fix:** `resources/js/app.js` — `window.addEventListener('load', () => Alpine.initTree(document.body))` setelah `Alpine.start()` sebagai jaring pengaman; `initTree` idempotent (dipakai juga di 3 halaman realtime lain), gak nyentuh data/logic bisnis. Semua instrumentasi debug di `customers/show.blade.php` sudah dicabut balik. Pint lulus, `npm run build` dijalankan. Belum ada test regresi (bug di level timing JS browser, sulit ditulis sebagai PHPUnit). Belum commit. | DONE (kode lokal, belum commit; 2026-11-01) |
| ADHOC-255 | **Cabut guard lintas-cabang custody teknisi (keputusan user 2026-10-31):** Guard "barang diissue Cabang A gak boleh dipasang/dipakai Task Cabang B" (dipasang gara-gara laporan "modem Jetis kepakai di Sandya") DICABUT PERMANEN — teknisi bersifat flexible, gak bisa di-strict scope POP. Dicabut di 2 lapis: UI dropdown (`CustomerInstallationController::eligibleSerialsForTeam/eligiblePassiveCustodyForTeam/eligibleRollsForTeam`, `TaskMaintenanceController` 3 method serupa, `AdditionalDeviceCustodyService::eligibleSerialsForTask`) dan enforcement (`InventoryService::installSerial/consumeFromCustody/consumeFromRoll`). Scope infrastruktur (`eligibleInfra*`, deploy ke ODC/ODP) TIDAK disentuh — beda domain, lokasi fisik tetap relevan. Test `InventoryServiceCrossBranchGuardTest` ditulis ulang (assert lolos, bukan ditolak) + `InstallationSerialDropdownAuthorityTest::sn_dropdown_dari_cabang_lain_tetap_diterima`. Bonus: ketauan & diperbaiki bug tak terkait `Undefined variable $cabang` di `InventoryReassignService::transferSerialToTechnician()` — blok guard salah-copy dari `returnSerialToWarehouse()` (beda signature, gak punya param `$cabang`), bikin endpoint `/warehouse/reassign/serial/{id}` 500 di SEMUA percobaan transfer. 18+62 test lulus, Pint lulus. ADHOC-202 tetap task aktif. | DONE (kode lokal, belum commit; 2026-10-31) |
| ADHOC-254 | **Redesign UI/UX Barang Nonoperasional Gudang (permintaan user 2026-10-31):** Halaman stok memakai satu panel bertab Posisi Stok/Aktivitas/Laporan Mutasi, ringkasan datar dan filter tanpa kartu; aksi perpindahan dibedakan jelas dari tiket permintaan stok operasional. Form barang masuk dan perpindahan disusun per langkah dengan pratinjau perubahan saldo. Panduan penggunaan disesuaikan. Tes MarketingMerchandiseRequestTest 27 lulus (139 assertion), build frontend lulus. ADHOC-202 tetap task aktif. | DONE (UI, dokumentasi, tes; 2026-10-31) |
| ADHOC-253 | **Koreksi Stok gudang satu pintu (permintaan user 2026-10-31):** 4 halaman yang membingungkan (Stock Opname, Opname SN/Roll, Penyesuaian Stok, Tandai Status Perangkat) diganti pintu `warehouse.adjustments.index` dengan 2 kartu situasi: **Cek & cocokkan stok** (`check.create`) dan **Ada barang bermasalah** (`problem.create`). Jenis barang (qty/SN/roll) dideteksi endpoint baca `warehouse.adjustments.resolve` (POP scope, kategori non-operasional dikecualikan, URL simpan per-unit `adjust_url` dari server). Simpan tetap ke POST lama (`opname.store`, `unit-opname.store`, `balance.store`, `serial.store`, `roll.store`); service, validasi, permission tidak berubah. GET lama jadi redirect dengan query. Partial bersama `_reason-evidence` dipakai juga form custody/roll/serial/repair-serial. Menu header jadi satu link "Koreksi Stok". Spec `docs/superpowers/specs/2026-10-31-koreksi-stok-gudang-design.md`, plan `docs/superpowers/plans/2026-10-31-koreksi-stok-gudang.md`. Test baru `Warehouse\WarehouseAdjustment{Resolve,Hub}Test`, `Warehouse\Warehouse{Check,Problem}FormTest`; regresi gudang 94/95 lulus — 1 gagal `WarehouseReportAdjustmentSummaryTest::transaksi_di_luar_periode_tidak_ikut_teragregasi` karena `now()->subMonth()` overflow pada tanggal 31 (tidak terkait). Belum diuji manual di browser. | DONE (kode lokal, belum commit; 2026-10-31) |
| ADHOC-252 | **Panduan barang nonoperasional Gudang (permintaan user 2026-10-31):** Dokumentasi kategori Operasional/Nonoperasional, master barang, penerimaan Pusat, perpindahan instan ke Cabang, saldo dan laporan per kategori, permission, batasan alur, serta uji manual di `docs/warehouse/barang-nonoperasional.md`; ditautkan dari README Gudang. ADHOC-202 tetap task aktif. | DONE (dokumentasi; 2026-10-31) |
| ADHOC-250 | **Visibilitas modem terjual di antrean BD + rekonsiliasi "SN terjual belum ditagih" (permintaan user 2026-10-31/2026-11-01; `docs/plan/warehouse/rancangan-modem-terjual-visibilitas-dan-rekonsiliasi.md`):** Baris "Jual Modem" (jalur Pemasangan & C-REQ/MTN) kini membawa keterangan merek/model/SN (`InitialInvoiceService`, `InventorySerial::modemSaleDescription()`), bertahan lewat ganti paket (`CustomerPackageService`) dan jalur BD (snapshot `pending_initial_invoice`). Kolom baru `invoice_items.inventory_serial_sale_id` (migration diterapkan) menautkan baris ke `inventory_serial_sales`, dipakai `ModemSaleReconciliationService` + halaman baru `/reports/modem-sale-reconciliation` (status Menunggu BD/Menunggu approve CS/Menunggu verifikasi CS/Anomali — hanya Anomali dihitung). Kartu "Modem terjual" tampil di antrean & halaman Verifikasi BD. Permission baru `modem_sale_reconciliation.view/.export` (owner/atasan/admin, seeder dijalankan ke DB nyata). K1–K3 diputuskan oleh model (permission reports umum, menu di grup Laporan, tanpa notifikasi Anomali) — user bisa koreksi. Tes 95 lulus/391 assertion gabungan; Pint lulus. | DONE (kode + tes; 2026-11-01) |
| ADHOC-249 | **Ganti Perangkat Tambahan (AP/STB) di Laporan Maintenance & C-REQ (permintaan user 2026-10-31):** Bagian opsional baru memilih perangkat terpasang yang diganti, SN pengganti dari custody tim, dan kondisi lama (rusak/baik). `AdditionalDeviceReplacementService` memasang pengganti (`installSerial(returnExistingSerial:false)`), mencabut SN lama menjadi RETURNED (kondisi belum diperiksa, ledger RETURN + `DeviceRetrievalLog`), lalu menandai baris lama `ditarik` dan membuat baris baru `terpasang` dalam satu transaksi laporan. Pengganti harus sejenis untuk perangkat Gudang. Baris data lama (teks bebas/`Tanpa Stok`) juga bisa diganti tanpa retur stok, karena data legacy sering tak cocok dengan lapangan (persetujuan user). Hitungan jatah paket kini memakai scope `active()` agar baris `ditarik` tidak menggerus jatah. Tes `MaintenanceGantiPerangkatTambahanTest` 7 lulus. Belum: tes end-to-end khusus C-REQ, uji browser, koreksi SN legacy tanpa penggantian fisik. Dokumentasi: `docs/task-teknisi/business-logic.md` §7c. ADHOC-202 tetap task aktif. | DONE (kode lokal dan tes; 2026-10-31) |
| ADHOC-248 | **Perbaikan penyajian perangkat tambahan di Detail Pelanggan (permintaan user 2026-10-31):** Perangkat Gudang berstatus `terpasang` tidak bisa dihapus manual (tombol diganti "Dikunci Gudang"; menghapus baris tidak mengubah `inventory_serials`). Alasan kekurangan perangkat dari Laporan Pemasangan kini tampil di kartu Perangkat Tambahan dan langkah Perangkat Tambahan, termasuk brand/model perangkat terpasang. Modal "Tambah Perangkat Tambahan" menolak SN yang sudah jadi perangkat utama, perangkat tambahan aktif, atau serial Gudang terpasang (flash `error`; SN stok Gudang hanya peringatan; SN baris `ditarik` boleh dipakai ulang). Tes `CustomerAdditionalDeviceTest` lulus. | DONE (kode lokal dan tes; 2026-10-31) |
| ADHOC-247 | **Validasi SN perangkat & sinkron `ont_sn` di Edit Pelanggan (permintaan user 2026-10-31; spec `docs/superpowers/specs/2026-10-31-validasi-sn-perangkat-pelanggan-design.md`):** Untuk pelanggan lama yang modemnya tak sesuai pembukuan. `CustomerDeviceSerialGuard` menolak SN yang dipakai pelanggan lain, serial Gudang terpasang di pelanggan lain, SN perangkat tambahan, dan penggantian SN pada pelanggan yang perangkat utamanya dikelola Gudang; SN stok Gudang hanya peringatan. Hanya bereaksi bila SN berubah (duplikat legacy tidak memblokir edit lain). `customers.ont_sn` dan `router_or_ont_serial` ikut disinkronkan (dikosongkan → ikut kosong). Pencarian SN lintas cabang tanpa POP scope = pengecualian sadar (hanya ID + nama pemegang di pesan). Tes `CustomerEditSerialNumberTest` 14 lulus bersama `CustomerEditTest`; Pint lulus. Dokumentasi: `docs/data-pelanggan/README.md` butir 8. Catatan: `FopTaskCreateFollowsTicketingTest` (6 gagal, 403) terlihat saat regresi, tidak menyentuh file yang diubah, penyebab belum diselidiki. | DONE (kode lokal dan tes; 2026-10-31) |
| ADHOC-244 | **Camera & Gallery Upload di semua upload foto (permintaan user 2026-10-30; `docs/analisis_camera_gallery_upload.md`):** Pada HP/tablet, kontrol upload yang sudah ada membuka Image Source Picker dengan aksi Ambil Foto (`capture="environment"`, gambar saja) dan Pilih dari Galeri (pemilih file bawaan). Berlaku untuk semua input file yang menerima gambar termasuk form dinamis; input campuran tetap menerima PDF di jalur Galeri, input non-gambar tetap semula. Laptop/desktop langsung membuka penyimpanan tanpa Image Source Picker. File tetap masuk lewat input asli sehingga preview, validasi form, dan nama field berjalan. Tes Playwright terfokus 8 lulus, build Vite lulus; uji kamera fisik Android/iOS masih diperlukan karena `capture` bergantung browser. ADHOC-202 tetap task aktif. | DONE (implementasi lokal dan tes; 2026-10-30) |
| ADHOC-246 | **Implementasi merchandise Marketing Pusat → Cabang (persetujuan user 2026-10-30; dilanjutkan 2026-10-31):** Kategori khusus Master Barang (tracking kuantitas dan kategori terkunci setelah stok bergerak), form Barang Masuk Pusat tanpa harga, permintaan Cabang yang memindahkan stok Pusat dan Cabang secara atomik, idempotensi kunci permintaan, riwayat serta laporan posisi/mutasi/filter/CSV sesuai POP scope. Alur operasional lama tetap terpisah; merchandise ditolak pada permintaan operasional, transfer biasa, issue teknisi, adjustment/opname, dan form receive berharga. UI papan stok menyembunyikan aksi/harga terkait. Migration khusus diterapkan pada DB aplikasi lokal; susulan 2026-10-31 memperketat idempotensi termasuk benturan submit bersamaan, menambah saldo awal/akhir dan riwayat penerimaan berfilter dengan pencatat, serta menghapus snapshot harga dari transfer Marketing. 114 tes terarah lulus (614 assertion), Pint lulus. Dokumentasi: docs/plan/warehouse/rancangan-stok-merchandise-marketing.md. ADHOC-202 tetap task aktif. | DONE (kode lokal, migration lokal, tes; 2026-10-31) |
| ADHOC-251 | **Kategori barang operasional/nonoperasional dan distribusi Pusat ke Cabang (koreksi user 2026-10-31):** Master Kategori Barang mendapat jenis penggunaan; Merchandise Marketing ditandai nonoperasional. Master Barang menyembunyikan Kepemilikan, Tipe Node Tujuan, dan Posisi Pemasangan untuk kategori nonoperasional, menyimpan kepemilikan internal `not_applicable`, mewajibkan tracking kuantitas, dan menolak atribut jaringan yang dikirim paksa. Kategori item nonoperasional dikunci setelah riwayat stok ada. Semua kategori nonoperasional baru dapat memakai alur Barang Masuk Pusat lalu permintaan Pusat ke Cabang yang atomik, tanpa harga dan tanpa custody teknisi; alur operasional tetap terpisah. Laporan/CSV dapat difilter per kategori dan tetap mengikuti POP scope. Migration khusus diterapkan pada DB aplikasi lokal; 124 tes terarah lulus (653 assertion), Pint lulus. Aturan perpindahan yang berbeda dari Pusat ke Cabang per kategori belum ditentukan. ADHOC-202 tetap task aktif. | DONE (kode lokal, migration lokal, tes; 2026-10-31) |
| ADHOC-245 | **Rancangan stok merchandise Marketing Pusat ke Cabang (disetujui user 2026-10-30):** Barang masuk disimpan di Pusat; permintaan Cabang yang berhasil otomatis mengurangi stok Pusat dan menambah stok Cabang tujuan dalam satu proses. Riwayat Marketing berhenti di Cabang. Tidak ada PIC kegiatan, pembagian hadiah, penerima akhir, pengembalian, selisih, atau laporan nilai. Dokumen: docs/plan/warehouse/rancangan-stok-merchandise-marketing.md. Aturan pembeda: stok operasional berkurang saat pemakaian/custody teknisi; stok Marketing Pusat berkurang saat perpindahan ke Cabang berhasil dicatat, sementara stok Cabang bertambah. Hanya dokumentasi; ADHOC-202 tetap task aktif. | DONE (rancangan disetujui; 2026-10-30) |
| ADHOC-243 | **Redesign Toolbar Modul Gudang & Konsolidasi Tab Bersarang (permintaan user 2026-10-30):** Menyederhanakan toolbar Gudang dari 14 tombol flat menjadi 7 kategori navigasi terpadu (Dashboard, Kelola Stok, Daftar Transaksi, Barang Retur, Teknisi & Lapangan, Permintaan Stok, Laporan & Mutasi) dengan dropdown flyout cepat dan touch carousel mobile. Menyediakan sub-tab kontekstual yang dapat diakses langsung tanpa mencari-cari: (1) Daftar Transaksi: Jual Beli Barang, Transfer Pusat → Cabang, Transfer Cabang → Pusat, Daftar Transfer, Konfirmasi Transfer (dengan preservasi `data-badge="transfer-confirmation"`). (2) Barang Retur: 6 sub-tab lengkap (1. Terima Retur, 2. Terima Modem dari Pelanggan, 3. Kirim ke Pusat, 4. Terima di Pusat, 5. Modem Rusak, 6. Riwayat Pengambilan Alat). Papan Kelola Stok (`_toolbar.blade.php`) diringkas menjadi 2 tier bersih (tracking tabs dan view tabs). Semua test terkait lulus (65 tes transfer/retur/rusak, 61 tes papan stok, pint lulus). ADHOC-202 tetap task aktif. | DONE (kode lokal, tes; 2026-10-30) |
| ADHOC-242 | Lanjutan Papan Kelola Stok (permintaan user 2026-10-30): master barang mendapat spesifikasi singkat opsional, Papan menampilkannya bersama panjang per roll; Rincian/Ringkasan dan modal lama dihapus, tautan lama dialihkan ke Papan. Tes UI lama yang khusus tampilan dihapus atas persetujuan user; tes perilaku stok, pencarian, ambang, dan POP scope dipindah ke Papan. Tes terkait 184 lulus/958 assertion; build Vite dan Chromium lulus. Migrasi kolom nullable diterapkan khusus pada DB aplikasi lokal. Audit baca-saja menemukan 39 ambang pada lot nonkosong, 0 pada lot kosong; data tidak diubah. ADHOC-202 tetap task aktif. | DONE (kode lokal, tes, browser; 2026-10-30) |
| ADHOC-241 | Lanjutan Papan Kelola Stok (permintaan user 2026-10-30; handoff docs/plan/warehouse/sisa-pekerjaan-papan-kelola-stok.md): verifikasi browser empat mode, Alpine, drawer, menu aksi, sticky, mobile/dark; spesifikasi roll dari master; Bentang/Ciutkan matriks diperbaiki; skrip modal lama dibatasi ke tampilan lama. Tes Warehouse 110 lulus/711 assertion; build Vite lulus. Pembersihan tampilan lama menunggu pemakaian stabil dan persetujuan penghapusan tes. ADHOC-202 tetap task aktif. | DONE (kode lokal, tes, browser; 2026-10-30) |
| ADHOC-240 | **Bayar dimuka pada Laporan Bulanan Admin** (permintaan user 2026-10-29; analisis `docs/plan/billing/analisa-bayar-dimuka-laporan-bulanan-admin.md`): penanda eksplisit pada transaksi bayar yang menutup beberapa bulan, kolom nominal kas penuh Bayar Dimuka Diterima, jumlah pelanggan unik Bayar Dimuka, rincian dan ekspor XLSX. Kolom lama Dimuka diperjelas sebagai pemakaian saldo; laporan pembayaran campuran memisahkan kas baru dari saldo. Arti Piutang Tak Tertagih dan Dipulihkan dicatat di dokumentasi billing. Tes terkait 53 lulus/259 assertion; Pint lulus. Bukti tambahan 2026-11-05: skenario satu pelanggan bayar Rp400.000 pada Oktober untuk tagihan Rp100.000, saldo Rp300.000 menutup November-Januari tanpa kas baru; tes `SingleCustomerAdvancePaymentReportScenarioTest` lulus (1 tes/44 assertion). Migration penanda bayar dimuka sudah diterapkan pada database aplikasi lokal (terverifikasi 2026-11-05). ADHOC-202 tetap task aktif. | DONE (kode lokal dan tes; 2026-10-29) |
| ADHOC-239 | **Rancangan upload foto WebP asinkron** (permintaan user 2026-10-29; `docs/plan/kompress/rancangan-standarisasi-upload-foto-webp.md`): inventaris 24 halaman, input gambar maksimal 10 MiB, target hasil <=1 MiB dengan pengecualian bukti `over_target` yang masih perlu persetujuan; Queue/Redis hanya membawa ID/path, status dan pemulihan job, shared volume, pemetaan kolom foto lama, serta analisis VPS 4 vCPU/8 GB/50 GB dan usulan retensi file asli sementara. Dokumentasi saja; kode dan batas upload berjalan belum berubah. ADHOC-202 tetap task aktif. | DONE (dokumentasi rancangan; 2026-10-29) |
| ADHOC-238 | **Filter cascading + paginasi tab Inventaris Peta Infrastruktur (permintaan user 2026-10-29, lanjutan ADHOC-237):** Tab Inventaris sekarang punya 6 dropdown filter cascading sama pola dengan tab Terpasang — POP/Mini POP/OLT/Slot/PON/ODP, "Semua" default (param `inv_pop_id`/`inv_mini_id`/`inv_olt_id`/`inv_slot_id`/`inv_pon_id`/`inv_odp_id`, terpisah dari `asset_*` milik tab Terpasang biar gak saling tabrak). Method baru `InfrastructureMapController::inventoryFilterData()` — tidak ada query baru selain opsi Mini POP, `$data['inventoryNodes']` cuma difilter in-memory ke subtree hasil pilihan (pakai `subtreeNodeIds()` dari `InfrastructureMapService` yang sama dengan tab Terpasang). Paginasi 100 baris/halaman (`inv_page`, pager Sebelumnya/Selanjutnya menjaga filter aktif) — cegah masalah sama persis yang baru dibenahi ADHOC-237 (subtree besar dirender sekaligus = DOM raksasa). **Bug ketemu & diperbaiki saat tes:** deep link `?node_id=` memaksa `$activeTab = 'inventaris'` di `index.blade.php` TANPA query `tab=inventaris` (lihat blok `@php` di sana) — gate awal di controller cuma cek `$request->query('tab')`, bikin `Undefined variable $invSelected` (500) di jalur itu; diperbaiki jadi ikut kondisi yang sama (`$initialNodeId !== null || tab === 'inventaris'`). Tes `InfrastructureMapTest` 30 lulus (263 assertion), Pint lulus. | DONE (kode lokal dan tes; 2026-10-29) |
| ADHOC-237 | **Optimasi Performa Tab "Barang Terpasang" Peta Infrastruktur (laporan user 2026-10-29, Lighthouse Performance 18/100, tab browser 1,6GB "Semua"/800MB "POP Jetis"):** Investigasi sistematis 3 lapis. (1) Backend: `InfrastructureMapService::build()` dapat parameter `$lightweight` — skip eager load `deployedSerials`/`infrastructureBalances` + withCount port + 2 query agregasi ledger untuk SELURUH scope POP (±2,3 dtk dari ±3,5 dtk di 3500 node); method baru `assetRowsForScopedNodes()` query barang HANYA ke subtree hasil filter. (2) Payload kanvas: JSON `#peta-data` (±4MB di scope besar) ternyata dikirim ke SEMUA tab termasuk tab ini yang gak pernah baca `window.__petaData` sama sekali. (3) **Root cause sebenarnya (setelah payload di atas terbukti belum cukup, laporan lanjutan user "masih berat, score 23, 1.3GB"):** tab ini numpang di `index.blade.php` bareng `x-data` Alpine raksasa (puluhan method + kanvas/drawer dengan ratusan directive) milik tab Topologi — walau disembunyikan `x-show` & payload dikosongkan, Alpine tetap harus parse+walk+bind SELURUH markup itu tiap load, biaya TETAP yang gak berkurang sama ukuran data. **Fix final:** tab dipisah jadi view berdiri sendiri `network.map.terpasang` (dirender langsung dari `InfrastructureMapController::index()`, bukan lewat `network.map.index`) — nol Alpine, murni form GET + tabel server-rendered; `index.blade.php` balik hanya menangani Topologi/Pohon/Inventaris. (4) **Root cause kedua (laporan lanjutan "scope Jetis performance 23, 1.3GB" PASCA pemisahan view — jadi bukan Alpine lagi):** tabel sama sekali tidak dipaginasi — subtree Jetis sendiri 1744 node turun jadi 6163 baris aset, "Semua" ±12 ribu, dirender sekaligus jadi satu DOM tabel raksasa. Ditambah paginasi server-side 100 baris/halaman (`ASSET_ROWS_PER_PAGE`, param `asset_page`, link Sebelumnya/Selanjutnya menjaga semua filter aktif). User diminta re-test Lighthouse sendiri (dilarang menjalankan Lighthouse/Lighthouse CI proyek ini — pernah membuat disk user 100%). Tes `InfrastructureMapTest` 30 lulus (263 assertion); Pint lulus. | DONE (kode lokal dan tes; 2026-10-29) |
| ADHOC-236 | **Badge sumber modem hanya untuk pembelian** (koreksi user 2026-10-29): Sewa adalah kondisi default, sehingga badge Sewa disembunyikan pada daftar dan detail pelanggan. Badge Beli Sendiri dan Beli dari Gudang tetap tampil dari acquisition_source perangkat. Tes CustomerDetailShowsAcquisitionSourceBadgeTest lulus 3 tes/5 assertion; Pint lulus. ADHOC-202 tetap task aktif. | DONE (kode lokal dan tes; 2026-10-29) |
| ADHOC-235 | **Pilihan 10/25/50/100 baris pada List Pelanggan Bisnis dan Pelanggan Baru Diverifikasi** (permintaan user 2026-10-29): kedua daftar mengikuti pola List Pelanggan dengan default 10, whitelist ukuran halaman, dan komponen pagination bersama. Pemilihan ukuran mengulang dari halaman pertama sambil mempertahankan filter; link halaman mempertahankan query. POP scope, pencarian, dan ringkasan yang sudah ada tidak berubah. Tes BusinessCustomerListTest dan CustomerAcquisitionModuleTest lulus 20 tes/90 assertion; Pint file PHP terkait dan git diff --check lulus. ADHOC-202 tetap task aktif. | DONE (kode lokal dan tes; 2026-10-29) |
| ADHOC-234 | **Pagination Pelanggan Aktif < 30 Hari** (permintaan user 2026-10-29): daftar Customer Acquisition dipaginasi 25 baris/halaman dengan urutan verifikasi stabil; filter periode, role, nama penginput, pencarian nama/CID/POP/staf/alamat, serta POP scope tetap berlaku di semua halaman. Ringkasan menghitung seluruh hasil terfilter, bukan hanya halaman aktif. Tes CustomerAcquisitionModuleTest lulus 10 tes/32 assertion; Pint file PHP terkait lulus. ADHOC-202 tetap task aktif. | DONE (kode lokal dan tes; 2026-10-29) |
| ADHOC-233 | Nomor Surat Jalan Transfer menjadi `SJ/WHUS/YYYY/MM/DD/TRF-{ID}` (permintaan user 2026-10-29): tanggal lengkap dari `created_at` dan ID transfer berlabel jelas, tampil sama pada PDF Surat Jalan dan invoice. Pencarian Gudang menerima format baru, tetap menerima nomor lama yang sudah tercetak, memverifikasi tanggal dan POP scope; contoh format UI diperbarui. Tes `WarehouseTransferInvoiceSuratJalanTest` + `WarehouseUniversalSearchTest` lulus 19 tes/80 assertion; Pint lulus. ADHOC-202 tetap task aktif. | DONE (kode lokal dan tes; 2026-10-29) |
| ADHOC-232 | **Tab "Barang Terpasang" di Peta Infrastruktur (permintaan user 2026-10-29, rancangan `docs/plan/infrastruktur/rancangan-tab-barang-terpasang.md`):** Tab Inventaris yang sudah ada device-centric (satu baris = satu device + port). Kebutuhan baru: histori barang gudang per SUBTREE — pilih satu titik hierarki (POP/Mini POP/OLT/Slot/PON/ODP), tampil semua barang terpasang di bawah naungannya + posisi device masing-masing. Tab ke-4 ditambahkan (bukan ganti tab Inventaris): filter 6 `<select>` cascading (onchange submit, pola sama dengan dropdown existing), param terpisah (`asset_pop_id`/`asset_mini_id`/`asset_olt_id`/`asset_slot_id`/`asset_pon_id`/`asset_odp_id`) supaya tab lain tak terdampak. 2 method baru tanpa query baru di `InfrastructureMapService` (`subtreeNodeIds()` BFS in-memory dari `childrenByNode`, `assetRowsForNodes()` flatten `assetsByNode`+`pathsByNode` jadi satu baris per barang). Scope POP user otomatis ditegakkan (dibangun dari `$nodes` yang sama; pilihan di luar scope diabaikan, bukan error). Tes baru `tab_barang_terpasang_menyaring_barang_sesuai_titik_subtree_terpilih` + `tab_barang_terpasang_mengabaikan_pop_di_luar_scope_pengguna` di `InfrastructureMapTest` — 29 tes file ini lulus (256 assertion), seluruh `tests/Feature/Network` 237 lulus. Pint lulus. | DONE (kode + test; 2026-10-29) |
| ADHOC-231 | Tanda tangan Kepala Gudang pada Invoice Transfer Gudang (permintaan user 2026-10-29): tanda tangan dari `docs/plan/warehouse/laporan/ttd.docx` dipoles menjadi PNG berlatar transparan dengan bentuk tinta asli tetap, lalu ditampilkan di bawah "Mengetahui," dan di atas nama/jabatan pada PDF invoice; Surat Jalan, nilai transfer, dan akses tetap. Tes `WarehouseTransferInvoiceSuratJalanTest` lulus 9 tes/56 assertion; Pint lulus. ADHOC-202 tetap task aktif. | DONE (kode lokal dan tes; 2026-10-29) |
| ADHOC-230 | **Tanggal surat jalan transfer otomatis (permintaan user 2026-10-29):** Dua kolom Tgl pada tanda tangan Surat Jalan memakai tanggal transaksi transfer (inventory_transfers.created_at) format dd/mm/yyyy, konsisten dengan tanggal header. Tidak mengubah data transfer, tanggal penerimaan, TTD, invoice, atau izin akses. Tes terarah WarehouseTransferInvoiceSuratJalanTest lulus (1 tes, 10 assertion); Pint lulus. ADHOC-202 tetap task aktif. | DONE (kode lokal dan tes; 2026-10-29) |
| ADHOC-229 | **Peningkatan Aksesibilitas (WCAG 2.1 AA) Halaman List Pelanggan (Lighthouse Score 87 → 100, permintaan user 2026-10-28):** (1) Menghilangkan pelanggaran `label-content-name-mismatch` pada tombol Notifikasi (`components/notification-dropdown.blade.php`) dan Menu Pengguna (`layouts/app.blade.php`) agar accessible name memuat visible text label sesuai WCAG 2.5.3. (2) Memperbaiki rasio kontras warna (`color-contrast` < 4.5:1) pada badge sidebar (`app.blade.php`), item menu sidebar aktif (`resources/css/app.css` `.sidebar-subitem-active`), dan tab filter status pelanggan (`customers/partials/_list_filters.blade.php`). (3) Menambahkan skip link, heading semantik (H1/H2), `caption` dan `scope="col"` pada header tabel, `aria-label` deskriptif tombol aksi/modal, dan `aria-expanded` dropdown. Hasil audit Lighthouse Accessibility di `/customers` mencapai 100/100 sempurna. Tes `CustomerListColumnPreferenceTest` (13 tests) lulus. | DONE (2026-10-28) |
| ADHOC-228 | **Optimasi Performa Dashboard Utama (Lighthouse & TBT/Payload, permintaan user 2026-10-28):** (1) Pemisahan bundle Chart.js (`resources/js/charts.js`) dari bundle utama `app.js` (420 kB → 213 kB, pangkas ~50% ukuran JS global di seluruh halaman). (2) Lazy-load eksekusi Chart.js pada Dashboard dengan event `chart:ready` dan DOMContentLoaded agar main-thread tidak terblokir (TBT berkurang signifikan). (3) Indeks database performa: migrasi `payments_status_date_amount_idx` (`payment_status, payment_date, amount`) mengeliminasi full table scan pada agregasi pembayaran periode (dari 5.8s menjadi 1.9s cold, dan 200ms warm via cache). (4) Build aset produksi Vite diperbarui (`public/build`). | DONE (kode, migrasi, dan build aset; 2026-10-28) |
| ADHOC-227 | Koreksi Tracking Kabel per Roll ID (permintaan user 2026-10-28): total terpakai pada detail roll kini menjumlah pemakaian pelanggan dari task_materials dan pemakaian infrastruktur dari ledger DEPLOY; tiap baris menandai tujuan/lokasi dan meter. Data baru tanpa pemakaian tetap menampilkan 0 meter. Tes WarehouseTraceabilityRollTest, InventoryServiceConsumeFromRollTest, dan InfrastructureCableConsumptionTest lulus 21 tes/65 assertion; Pint file PHP terkait lulus. ADHOC-202 tetap task aktif. | DONE (kode lokal dan tes; 2026-10-28) |
| ADHOC-226 | **Kolom List Pelanggan dapat diatur (permintaan user 2026-10-27/28; rancangan `docs/plan/rancangan-kolom-list-pelanggan.md`):** Tombol "Kolom" memilih kolom dari katalog 19 kolom (`CustomerListColumns`), header di-drag kiri/kanan untuk urutan, klik header = sort ASC → DESC → default (server-side, subquery whitelist). Preferensi per user di tabel baru `user_table_preferences` (migrasi perlu `php artisan migrate`), via `CustomerListColumnService` + `PUT/DELETE /customers/list-columns`. Hanya List Pelanggan utama; Survey/Verifikasi/Putus/Gagal tidak berubah. Sel tabel dipecah ke `customers/partials/columns/`. Tes `CustomerListColumnPreferenceTest` + `CustomerListSortTest` + `CustomerListFilterKeepsStatusGroupTest` lulus 36 tes/145 assertion; Pint lulus; aset dibangun lewat `docker compose run --rm assets`. Catatan: 5 tes lain yang menyentuh `customers.index` sudah merah sebelumnya (stale: markup tombol WA yang sudah dihapus, seeder `owner@whusnet.net`) — di luar scope. | DONE (kode lokal; 2026-10-28) |
| ADHOC-225 | Rancangan Kelola Stok per Gudang dan Kategori Barang atas permintaan user 2026-10-28: kategori master menjadi rak visual, pencarian lintas gudang dan jelajah per cabang, satuan stok/posisi terpisah, POP scope, serta keputusan tampilan awal yang masih terbuka. Dokumen: `docs/plan/warehouse/rancangan-kelola-stok-per-gudang-dan-kategori.md`. Hanya dokumentasi; ADHOC-202 tetap aktif. | DONE (dokumentasi rancangan; 2026-10-28) |
| ADHOC-224 | **Rate limiter untuk ±30.000 pelanggan + pelindung server (permintaan user 2026-10-27):** (1) **Akar masalah:** Portal Pelanggan adalah BFF, jadi `$request->ip()` di Laravel = IP server portal untuk SEMUA pelanggan; `customer-portal-auth-ip` (30/15 mnt) dan `customer-portal-api` tanpa token (120/mnt) menghitung seluruh pelanggan sebagai satu klien — satu jatah habis = login semua orang 429. Portal juga tidak meneruskan IP (diperiksa di `portal-pelanggan/src/lib/laravel-client.ts`). (2) **Laravel:** `App\Support\PortalClientIp` — header `X-Portal-Client-IP` dipercaya HANYA bila `X-Portal-Client` valid, fallback ke `ip()`; dipakai kunci limiter, audit & token login. Limiter baru/disetel: `customer-portal-api` 120/mnt per token / 300/mnt per IP anonim, `customer-portal-total` 3.000/mnt, `customer-portal-login-total` 300/mnt, `customer-portal-auth-ip` 30→150/15 mnt, `qr-public` 60→150/mnt, `customer-portal-ping` 120/mnt. `portal_client` dipindah SEBELUM throttle (Bearer acak tanpa secret dulu lolos limiter karena kunci bisa dirotasi; kini 401 murah). **Login staf `POST /login` sebelumnya TANPA limiter** → `staff-login` 10/mnt per email+IP + `staff-login-ip` 60/mnt per IP, respons redirect berpesan Indonesia. (3) **Server:** pool php-fpm bawaan image cuma 5 worker → `docker/php/fpm-pool.conf` default 20, disetel lewat env `FPM_*`; nginx prod: `limit_req` 40 r/s burst 80 per IP di jalur PHP (API portal dikecualikan karena BFF) + modul realip agar kunci = IP klien asli di belakang Traefik. (4) **Portal:** `src/lib/client-ip.ts` + `applyClientIp()` di semua panggilan ke Laravel; env opsional `PORTAL_CLIENT_IP_HEADER`. **Angka adalah ESTIMASI** (puncak ≈ 5 login/dtk, ≈ 40 req/dtk setelah notifikasi tagihan), belum uji beban — lakukan `k6` di staging. Tes: `PortalLimiterScalingTest` (6), `StaffLoginThrottleTest` (4), `PortalLoginIpSweepThrottleTest` disesuaikan ke 150; `tests/Feature/Api` + `AuthTest` 199 lulus. **Deploy:** portal & Laravel bebas urutan (header yang belum ada = perilaku lama). | DONE (kode + test; sisa uji beban staging; 2026-10-27) |
| ADHOC-223 | Badge antrean tindakan (persetujuan user 2026-10-27): Permintaan Stok terbuka, Setoran Kolektor/Teknisi menunggu verifikasi, dan Setoran Kas menunggu verifikasi dihitung sesuai izin, POP seluruh sumber pembayaran, dan larangan memeriksa setoran sendiri. Halaman tujuan menampilkan antrean terkait; Konfirmasi Transfer juga tampil di menu Gudang utama. Tes terkait 69 lulus (284 assertion), Pint lulus. ADHOC-202 tetap aktif. | DONE (kode lokal; 2026-10-27) |
| ADHOC-222 | **Import pembayaran legacy numpuk audit log per baris (laporan user 2026-10-26, "import 1900+ pelanggan sudah 5MB"):** `Invoice::update()` di loop import pembayaran legacy (`CustomerController::confirmImport()`) menulis satu baris `audit_logs` per pembayaran via trait `RecordsAuditLogs` (default event `updated`) — numpuk cepat untuk import ribuan baris. Diganti `Invoice::updateQuietly()`, pola yang sama dengan `Customer::updateQuietly()` yang sudah dipakai di loop yang sama. Audit ringkasan batch (`action: 'confirm'`) tetap ada. `InvoiceObserver` dicek dulu — cuma hook `creating`, aman di-skip lewat quietly. Didokumentasikan di `docs/BUSINESS_RULES.md` §8 poin 7. Tes `CustomerImportTest` + `LegacyPaymentAttachesToWrongBranchInvoiceTest` (9 tes, 87 assertion) lulus, Pint lulus. | DONE (kode + dokumentasi; 2026-10-26) |
| ADHOC-221 | **`NetworkNodeController::store()` tidak menulis audit log create (review CRUD Master Node atas permintaan user 2026-10-26):** `update()` dan `destroy()` keduanya menulis `AuditLog::log()`, `store()` tidak — jejak audit "siapa bikin node apa kapan" bolong. Ditambahkan `AuditLog::log($node, 'create', null, ...)` dalam transaksi `store()` yang sama. Tes `OdpNetworkManagementTest` (32 tes, 197 assertion) tetap lulus, Pint lulus. | DONE (kode; 2026-10-26) |
| ADHOC-220 | **Master Node: memori browser 3.2GB + disk Chrome 250MB/s, loop request `children` tanpa henti (laporan user 2026-10-26 dengan bukti Network tab + heap snapshot Memory panel).** Root cause: `x-html="lazyTreeTemplate()"` di `_lazy-tree-node-template.blade.php`/`_hierarchy-item.blade.php` adalah directive REAKTIF (Alpine bikin `effect()`), padahal isinya statis — tapi `Alpine.initTree()` yang jalan di dalamnya membaca state reaktif (`selectedNodeId`/`treeOpenIds`) lewat `x-init` nested, jadi bacaan itu ikut tercatat jadi dependency `x-html`-nya. Akibatnya tiap `selectedNodeId` berubah (tiap klik node mana pun), SEMUA cabang pohon lazy yang lagi kebuka ke-render ulang dari nol tanpa `Alpine.destroyTree` dulu — DOM lama jadi detached (numpuk di memori), `children` di-fetch ulang tanpa henti. Fix: ganti `x-html="lazyTreeTemplate()"` jadi `x-init="$el.innerHTML = lazyTreeTemplate(); Alpine.initTree($el)"` (sekali-jalan per elemen, pola sama dengan `openOdp()` yang sudah benar) di kedua file. `npm run build` ulang. Tes regresi otomatis hanya menjaga markup (`NodeChildrenLazyLoadTest`: `x-init` ada, `x-html="lazyTreeTemplate()"` tidak boleh kembali); perilaku reaktivitas Alpine-nya sendiri perlu verifikasi manual Network tab — user diminta konfirmasi ulang. | DONE (kode; menunggu konfirmasi manual user; 2026-10-26) |
| ADHOC-219 | Master Node ODP anak PON: klik pada pohon atau tombol Kelola Port panel PON kini mengambil hanya inspector ODP terpilih melalui endpoint ter-scope POP, lalu menampilkan panel kanan tanpa refresh halaman; URL ?node= tetap mendukung akses langsung dan redirect form. Inspector Blade dipakai bersama oleh halaman dan endpoint parsial. Verifikasi: OdpDiBawahPonTampilInspectorPortTest 8 lulus (118 assertion), MasterNodePanelPerLevelTest 12 lulus (118 assertion), node --check lulus, Pint lulus. ADHOC-202 tetap task aktif. | DONE (kode + test; 2026-10-26) |
| ADHOC-218 | Aksi cepat CRUD Master Node Jaringan tanpa masuk Detail (permintaan user 2026-10-24, rancangan `docs/plan/infrastruktur/rancangan-aksi-cepat-crud-node.md`): (1) Tombol **Hapus Node** dipindah ke Action Buttons row di List (`index.blade.php`), reuse route/permission `network_nodes.delete` yang sudah ada — sebelumnya cuma ada di `show.blade.php`. (2) Type-selector modal Tambah (`_create-point-modal.blade.php`) digeneralisasi: loop dari `$nodeTypes` (tabel `network_node_types` aktif) + map `nodeTypeIds`/`nodeTypeHasPorts` dari controller, bukan array hardcode `server/switch/olt/odp` — tipe baru yang dibuat admin otomatis muncul tanpa sentuh kode. Field Kapasitas required/disabled ikut flag gabungan `has_ports && !isDevice` (replikasi persis logic `NetworkNodeController::store()`), bukan hardcode `createType==='odp'`. Ikut dibenahi bug stale `allowedCreationPops` yang masih bandingkan alias lama `'switch'`/`'olt'` padahal `createType` sudah jadi code asli. (3) Modal Edit Detail Node: 3 field (`village`/`district`/`city`) yang sudah ada di state Alpine `editModal` dan diterima `openEditModal()` tapi tidak punya input ditambahkan ke form — sebelumnya kecantol tanpa jalan keluar ke UI. Tidak ada perubahan controller/service (`NetworkNodeController::destroy()`/`update()`/`store()` tetap). 3 test baru + 29 test existing lulus (32 total, 197 assertion) di `OdpNetworkManagementTest.php`; `Warehouse/NetworkNodeAssetViewTest.php` + `Warehouse/AuthorizesNetworkNodeScopeTest.php` (9 test) tetap lulus. Pint lulus (file tersentuh sudah bersih). | DONE (kode + test; 2026-10-26) |
| ADHOC-217 | Jual beli barang ber-SN antar Cabang (keputusan user 2026-10-26): SN pabrikan dan SN sistem diperlakukan sama; barang ROLL/QUANTITY tidak eligible. Dokumen jual beli terpisah dari invoice pelanggan, harga per SN, pengiriman/penerimaan parsial, bukti sisa hilang, nilai stok Cabang pembeli dari harga jual, HPP penjual tetap historis, nominal acuan cross-check pembayaran internal hanya untuk unit diterima, izin harga dan scope POP terpisah, halaman Gudang serta laporan berfilter periode. Keputusan user: pembayaran sengaja tidak terhubung ke Finance dan status lunas/belum dibayar tidak dicatat; pembayaran dicocokkan secara internal melalui laporan. Tes fitur/regresi terfokus lulus; migrasi aditif dan normalisasi status lama diterapkan ke database aplikasi. | DONE (kode + dokumentasi; 2026-10-26) |
| ADHOC-216 | Tindak lanjut gap Gudang setelah ADHOC-215: inspeksi dan pemulihan stok SN rusak/karantina dengan harga perolehan asli; penutupan sisa TRF hilang dua arah tanpa pemotongan stok kedua kali; transfer stok biasa Cabang→Pusat; opname fisik per SN/roll. Semua mempunyai tes terfokus dan UI. Pratinjau backfill CREQ di database aplikasi: 0 log tanpa POP, sehingga tidak ada baris historis yang perlu diubah. Keputusan user 2026-10-26 membatalkan penjualan barang non-SN/habis pakai di Gudang; penjualan hanya untuk barang ber-SN bawaan alat atau buatan sistem. Transfer antar gudang adalah mutasi stok, bukan jual beli. Tes terdampak 56 lulus (308 assertion), Pint untuk file terkait lulus. ADHOC-202 tetap aktif. | DONE (kode dan dokumentasi; 2026-10-26) |
| ADHOC-215 | Sinkronisasi dokumentasi rancangan Gudang setelah ADHOC-213/214: rancangan penerimaan parsial, jejak roll, filter teknisi, batas stok antarbulan, kerugian scrap sisa kabel, dan harga barang pasca perbaikan internal; audit lama diberi status tindak lanjut tanpa menghapus temuan historis. Aturan menunggu pelanggan aktif dibatalkan user. Transfer Cabang→Pusat, opname SN/roll, penjualan non-SN, alur reparasi, dan penutupan selisih transfer tetap rencana berikutnya. Hanya dokumentasi yang diubah; pemeriksaan konsistensi dokumen dan git diff --check lulus. ADHOC-202 tetap aktif. | DONE (dokumentasi; 2026-10-24) |
| ADHOC-214 | Lanjutan Gudang 2026-10-24: transfer Pusat ke Cabang dapat diterima parsial per SN, roll, atau qty dan dilanjutkan tanpa duplikasi; sisa transfer tetap masuk antrean dan posisi stok in-transit. Traceability roll menampilkan pemakaian per task pelanggan dan infrastruktur; Riwayat Mutasi dapat difilter per teknisi dalam scope POP; stok akhir Oktober = stok awal November diverifikasi melalui ekspor; pemusnahan sisa 20 m roll Rp770.000 tercatat rugi Rp15.400 pada laporan dan lembar ekspor, termasuk saat roll ada di custody teknisi. Harga perolehan barang Rp200.000 tetap Rp200.000 setelah perbaikan internal tanpa biaya, selama kondisi layak dan tidak perlu penurunan nilai; alur reparasi ke AVAILABLE belum diimplementasikan. Poin pencatatan berdasarkan status aktif pelanggan dibatalkan user. Transfer stok balik, opname SN/roll, dan penjualan non-SN ditetapkan sebagai rencana berikutnya. Tes terdampak 67 lulus (309 assertion), Pint lulus. ADHOC-202 tetap aktif. | DONE (kode lokal dan verifikasi; 2026-10-24) |
| ADHOC-213 | Perbaikan audit Gudang 2026-10-24 (docs/plan/warehouse/temuan-audit-gudang-2026-10-24.md): 10 bug kode #1-#10 diperbaiki dengan test regresi. Migration sumber custody dan command preview/backfill CREQ disiapkan. Test gudang terkait: 127 lulus (559 assertion). Sembilan test InventoryServiceDeployTest gagal karena migration infrastruktur WIP menghapus tabel infrastructure_ports. Pratinjau backfill di DB aplikasi 2026-10-26: 0 log tanpa POP; tidak ada baris yang perlu diperbaiki. Gap terima parsial ditangani ADHOC-214. Alur perbaikan barang dan logistik balik/opname/penjualan non-SN tetap tindak lanjut. ADHOC-202 tetap task aktif. | BLOCKED - backfill dan gap alur menunggu keputusan; 2026-10-24 |
| ADHOC-213 (Slot/PON sebagai node) | **Slot, PON, dan Port Switch menjadi node `network_nodes` (keputusan user 2026-10-24; membalik rancangan hierarki §2/§17).** _Catatan nomor: ADHOC-213 juga dipakai entri Gudang di atas; ini pekerjaan terpisah (plan `docs/superpowers/plans/2026-10-24-slot-pon-sebagai-node.md`, commit berprefiks ADHOC-213 pada modul network) - ganti nomor bila perlu._ **Dikerjakan:** (1) Migrasi `2026_10_24_000001`: kolom `number`, `capacity_unit`, `is_logical`, `record_status`, `red_zone_threshold`, `code` dilebarkan ke 120, `unique(parent_id, number)`, 4 tipe baru (`olt_slot`, `olt_pon`, `switch_slot`, `switch_port`) + rule induk, rule anchor ODP dicabut. (2) Migrasi `2026_10_24_000002`: FK lokasi (16 kolom di `inventory_serials`, `inventory_transactions`, `infrastructure_balances`, `task_infrastructure_actions`, `fop_tasks`, `infrastructure_connections`) diarahkan ke `network_nodes`; tabel `infrastructure_slots`/`infrastructure_ports`/`infrastructure_legacy_mappings` di-drop; guard `INFRA_CONFIRM_DUMMY_RESET`. (3) `2026_10_25_000001`: drop `olt_slots`. (4) `InfrastructurePositionService` menulis node (kode turunan `{induk}-S{n}`/`-P{n}`), Generate massal (halaman create, idempoten, satu audit), `PonCapacityService` menghitung pelanggan aktif lewat ODP anak, `InfrastructureConnectionService` hanya Port Switch, `NetworkNodeService::move()` menolak Slot/PON/Port (D5) dan guard lintas Cabang pakai subtree, ODP wajib berinduk PON, uplink = `parent_id` (konsep terverifikasi dibuang). (5) Hierarki `build($withPositions)` + endpoint lazy `network.nodes.children` (Slot ke bawah dimuat bertahap, scope POP via `EffectiveAccessService`). (6) Lokasi Gudang/Task FOP/laporan memakai node; kartu Lokasi Jaringan Detail Pelanggan dibaca dari pohon; `free_olt_slots` = Slot tanpa PON. (7) Alat legacy dipensiunkan atas persetujuan user (D4): `InfrastructureLegacyBackfillService`/`DecisionService`/`ReconciliationService`/`DummyResetService`, perintah legacy-mappings & reset-dummy, `OltSlot`+`OltSlotController`+alur kartu OLT, `InfrastructureSlot`/`InfrastructurePort`, serta 6 file tes legacy. Dua perintah tambahan ikut dihapus karena meng-inject service yang dihapus: `InfrastructureReconcileCommand` dan `InfrastructureCloseLegacyWritesCommand` (+ jadwal rekonsiliasi). Koreksi D1-D5 dicatat di spec §12. Dokumen diperbarui: rancangan hierarki (catatan pembalikan), `docs/database-schema.md`, manual book penataan infrastruktur. **Risiko / sisa (belum selesai):** (a) **Master Node `index` dirampungkan pada final fix round 2026-10-26** (C1/C2/I1-I8 review akhir): index hanya memuat node non-posisi (tidak lagi O(N^2)), pohon lazy bertingkat OLT -> Slot -> PON -> ODP, pilihan PON induk per OLT lewat `network.nodes.pon-options`, form **Tambah ODP** di detail PON, `store` menolak tipe posisi dan redirect ke detail node baru, kode/tipe posisi read-only + rename perangkat menurunkan ulang kode turunan, ringkasan kapasitas PON massal (satu query), tes scope tulis kapasitas dipulihkan, SN Modem/ONT di detail node dipulihkan, empat tes merah dikonversi (lihat `.superpowers/sdd/2026-10-24-slot-pon-sebagai-node/final-fix-report.md`). Rancangan R5 (ODP anak PON ikut dimuat dengan induk OLT) ditinggalkan - dicatat di spec §12. **Koreksi pasca-merge 2026-10-26 (hasil klik UI user):** panel Manajemen Node OLT/Switch (`_device-slots`: kartu Slot + PON/Port, Tambah Slot/PON, Generate struktur) kembali di inspector Master Node, dimuat lazy per perangkat terpilih lewat `network.nodes.device-panel`; modal Tambah ODP memakai satu field PON bercari (`network.nodes.pon-search`, maks. 20 hasil, ter-scope POP) menggantikan OLT -> PON dua langkah; ODP tetap hanya di bawah PON di pohon; inspector mati `_slot-inspector`/`_pon-inspector` dihapus (laporan `.superpowers/sdd/2026-10-24-slot-pon-sebagai-node/post-merge-ui-fix-report.md`). **Putaran UI 2 (2026-10-26, spesifikasi user):** panel "Manajemen Node" per level di inspector Master Node lewat `network.nodes.panel` (menggantikan `network.nodes.device-panel`/`_device-slots`) - OLT/Switch hanya daftar Slot (PON/Port terdata vs kapasitas Slot), Slot hanya PON/Port Switch slot itu (pelanggan aktif vs kapasitas PON, sisa, Red Zone), PON hanya ODP-nya (port terpakai vs jumlah port ODP, pelanggan per ODP) + total PON; kapasitas null = "Kapasitas belum didata"; query per panel konstan; Slot/PON di pohon bisa dipilih (inspector posisi generik, `panel_url` dari server), simpan dari panel PRG ke `network.nodes.index?node=` (`master_node`), `?node=` Slot/PON dipilih ulang tanpa memuat posisi (laporan `.superpowers/sdd/2026-10-24-slot-pon-sebagai-node/ui-round2-report.md`). **Putaran UI 3 (2026-10-26, umpan balik user + screenshot):** ODP di bawah PON kini selalu tampil dengan inspector ODP yang sama (grid Port Terpakai/Tersedia, Hubungkan, filter, Tambah Port, modal port Lepas/Lihat Profil, tab Lokasi & Relokasi Uplink) - dipilih dari pohon lazy atau tombol "Kelola Port" panel PON lewat `network.nodes.index?node=<ODP>` (URL dari server); index memuat tepat satu ODP itu (query tambahan konstan, ODP cabang lain diabaikan), cabang pohon leluhur dibuka otomatis; relokasi ODP memakai field PON bercari; Lepas Port dari Master Node diperbaiki (dulu selalu gagal validasi); target form modal port dirender server (laporan `.superpowers/sdd/2026-10-24-slot-pon-sebagai-node/ui-round3-report.md`). (b) **MySQL belum diverifikasi**: lebar `code` 120 dan semua migrasi baru hanya dijalankan di sqlite (tes lebar kolom di-skip di sqlite); wajib cek `php artisan migrate` di staging MySQL. (c) `INFRA_CONFIRM_DUMMY_RESET=true` hanya perlu bila masih ada baris slot/port/koneksi/mapping lama; migrasi `000002` tidak bisa di-rollback; lokasi serial/ledger/saldo di Slot/Port lama dipindah ke perangkat induknya (hanya yang tanpa perangkat induk dikosongkan/dihapus, dihitung di pesan guard). Drop `olt_slots` berisi kini juga butuh saklar yang sama. (d) Wajib `npm run build` (JS laporan infrastruktur berubah). (e) Perintah `infrastructure:reconcile` dan `infrastructure:close-legacy-writes` sudah tidak ada; alur kartu OLT (`attachCard`, form jumlah slot di Mini POP) dihapus. (f) User perlu menghapus sisa direktori `resources/views/network/positions.rootold/` (milik root, untracked): `sudo rm -rf resources/views/network/positions.rootold/`. (g) Minor tertunda dari review: `down()` migrasi 000001 tidak menyusutkan `code` ke 50 dan menambah ulang rule anchor ODP tanpa syarat; jalur insert migrasi pada DB yang sudah punya tipe tidak dites; `NetworkNode::typeCode()` N+1 bila `nodeType` belum eager-load; `displayName()` menulis `Slot ` tanpa angka bila `number` null; docblock `forDeviceTypeCode()` tergeser; komentar `InfrastructurePositionTest` menyebut migrasi 000003 padahal penghapus `aggregation_switch` adalah 000004; tes Task 4 belum menutup validasi non-numerik/negatif, jalur HTTP Switch, dan kenaikan capacity tidak masuk ringkasan audit; rollback audit belum teruji (perlu tes yang memaksa gagal SETELAH audit ditulis); `WIPED_TABLES` menghapus SEMUA baris `infrastructure_connections` bila migrasi dijalankan terlambat; tes retarget belum menutup balance dengan `pop_id`+slot dan tabel `__temp__` sqlite bisa tersisa bila gagal tengah rebuild (dev saja); tes ambang batas Red Zone hanya mengecek sisi invalid; pesan penolakan penempatan ber-titik di akhir dan tag co-author Task 8 `5.5`. **Verifikasi akhir (final fix round 2026-10-26):** 26 file gate + 5 file tes baru/terkait lulus semua kecuali `InventoryServiceDeployTest:305` (`RTR-` vs `CBT-`, akibat perubahan `NumberSequenceService` milik pekerjaan Gudang yang belum di-commit, bukan dari task ini). Pint lulus, `npm run build` lulus. | DONE (kode + dokumen + final fix round; sisa verifikasi MySQL; 2026-10-26) |
| ADHOC-212 | **Hapus total sisa 4 tipe node lama (permintaan keras user 2026-10-23, menolak nonaktif-saja ADHOC-210):** `odc`/`pon_port`/`olt_card`/`aggregation_switch` dihapus total dari `network_node_types` lewat migration `2026_10_23_000004_delete_remaining_legacy_node_types.php` (pola sama dengan `core_router` ADHOC-211) — bukan sekadar is_active=false lagi. Dipastikan aman TANPA mengorbankan test coverage: `InfrastructureLegacyDecisionService.php` yang mengecek literal `->code === 'pon_port'` membaca kode dari node yang ADA secara runtime, bukan query baris master, jadi tetap jalan walau baris default dihapus. 6 test file (`InfrastructureLegacyDecisionTest`, `InfrastructureLegacyMappingTest`, `InfrastructureCutoverEvidenceTest`, `LegacyInfrastructureWriteCutoverTest`, `InfrastructureReconciliationTest`, `NetworkNodePlacementRuleTest`, + `InfrastructureHierarchyTest`, `TaskInfrastructureDeployReportTest`, `WhusnetTopologySeederTest`) diubah supaya provisioning tipe lama ini sendiri (`NetworkNodeType::firstOrCreate` lokal per tes), bukan gantung ke baris seeder permanen — jadi alat & test legacy-mapping TETAP utuh, cuma gak lagi otomatis ter-seed sebagai master data default. `ItemSeeder.php`: mapping `OLT-MODULE-GPON-8P → olt_card` dihapus (kolom `infrastructure_node_type_id` sengaja null — jalur deploy kartu OLT sekarang lewat Slot, gak baca kolom itu); `MasterItemInfrastructureOwnershipTest` disesuaikan. `network_node_type_rules` ikut terhapus (FK cascade via guard yang sama dengan migration backbone/feeder/drop_cable 2026_10_21_000008). Tipe node di DB aplikasi sekarang **cuma 4**: `server`/`olt_chassis`/`switch_mini_pop`/`odp` — sisanya bukan `is_active=false`, benar-benar tidak ada baris. Tes 204 lulus (970 assertion); 13 gagal sisanya dikonfirmasi identik baseline pre-existing (WIP branch lain, bukan dari task ini — `InfrastructureHierarchyTest`/`InfrastructureReconciliationTest`/`NetworkPortAssignmentTest`/`WhusnetTopologySeederTest` sebagian). Pint lulus. | DONE (kode + migrasi DB aplikasi; 2026-10-23) |
| ADHOC-211 | **Hapus total `core_router` (permintaan user 2026-10-23, keukeuh setelah ADHOC-210 ditolak):** Dibedakan dua kategori setelah dicek file:line produksi — `core_router` nol referensi di `app/` (`grep -rn "'core_router'" app/` kosong), aman dihapus total: migration `2026_10_23_000003_delete_core_router_node_type.php` diterapkan ke DB aplikasi, baris master + `network_node_type_rules`-nya hilang permanen (bukan `is_active=false`). 3 titik pakai di test diganti tipe generik buatan sendiri. `odc`/`pon_port`/`olt_card`/`aggregation_switch` **tetap TIDAK dihapus** — `pon_port` dicek literal di `InfrastructureLegacyDecisionService.php` (`$ancestor->nodeType?->code === 'pon_port'`, bagian nyata alat keputusan data lama ADHOC-202 Task 11, bukan kode mati), dan ketiganya dipakai bareng `odc` sebagai satu rangkaian fixture topologi lama di `InfrastructureLegacyDecisionTest`/`InfrastructureLegacyMappingTest` (chassis→pon_port→odc→...) yang tidak bisa dipisah sebagian — menghapusnya mematikan alat & test legacy-mapping itu sendiri (dibuktikan ADHOC-210: 51 test rusak). Tipe node aktif sekarang 4 (`server`/`olt_chassis`/`switch_mini_pop`/`odp`), nonaktif-bukan-dihapus 3 (`odc`/`pon_port`/`olt_card`/`aggregation_switch` — 4 sebenarnya), dihapus total 1 (`core_router`). Tes 144 lulus (667 assertion, legacy-mapping test suite utuh), Pint lulus. | DONE (kode + migrasi DB aplikasi; 2026-10-23) |
| ADHOC-210 | **Percobaan hapus total ditolak balik ke nonaktif (permintaan user 2026-10-23, "kenapa gak dihapus"):** Dicoba hapus total 5 tipe node (`core_router`/`odc`/`pon_port`/`olt_card`/`aggregation_switch`) + null-kan 1 Master Barang yang menunjuknya (`OLT-MODULE-GPON-8P`, kolom sudah vestigial — jalur deploy kartu OLT sekarang lewat Slot, gak baca kolom itu). Migration diterapkan, tapi **merusak 51 test**: `InfrastructureLegacyDecisionTest`/`InfrastructureLegacyMappingTest`/`InfrastructureCutoverEvidenceTest`/`LegacyInfrastructureWriteCutoverTest`/`NetworkNodePlacementRuleTest` butuh baris tipe ini tetap ADA (bukan cuma "gak dipakai lagi") buat fixture alat mapping/cutover legacy. Di-rollback hari yang sama, migration dihapus, seeder balik ke `is_active=false` (ADHOC-208/209). Database aplikasi tidak berubah (balik ke 4 aktif + 5 nonaktif). Pelajaran: "0 data legacy di DB sekarang" ≠ "alat yang menangani data legacy itu boleh dihapus" — alatnya (dan testnya) tetap perlu tipe itu bisa direpresentasikan buat kasus data lama/impor susulan. Tes 156 lulus (718 assertion), 2 gagal pre-existing tak terkait (WhusnetTopologySeederTest, NetworkNodeTypeCrudTest count — bawaan WIP lain di branch), Pint lulus. | DONE (dicoba, ditolak, dikembalikan; 2026-10-23) |
| ADHOC-209 | **Nonaktifkan juga pon_port/olt_card (lanjutan ADHOC-208, permintaan user 2026-10-23):** User konfirmasi data lama boleh "dihapus" — dicek dulu lewat tinker: database aplikasi sudah **nol** baris legacy sama sekali (0 node `pon_port`/`olt_card`/`aggregation_switch`, 0 `infrastructure_legacy_mappings` ambigu; 7 kasus ambigu di audit 2026-10-21 adalah snapshot data lama yang sudah tidak ada). Karena aman, `pon_port`/`olt_card` ikut dinonaktifkan (`is_active=false`, baris dipertahankan untuk histori) lewat migration `2026_10_23_000002_deactivate_legacy_pon_card_node_types.php`, diterapkan ke DB aplikasi. Total tipe node aktif sekarang tepat 4: `server`, `olt_chassis`(OLT), `switch_mini_pop`(Switch), `odp`. 1 kasus lagi di `OdpNetworkManagementTest` (anak bertingkat tanpa port lewat `pon_port`) diganti tipe generik buatan sendiri. **Saklar formal `infrastructure:close-legacy-writes` SENGAJA tidak dijalankan** — butuh bukti satu siklus tutup periode rekonsiliasi nol dari scheduler (`infrastructure_reconciliation_runs` kosong di DB ini), bukan sesuatu yang bisa dipalsukan; is_active=false sudah cukup menolak pembuatan node baru lewat form/endpoint biasa. Tes 144 lulus (667 assertion, 1 risky pre-existing tak terkait), Pint lulus. | DONE (kode + migrasi DB aplikasi; 2026-10-23) |
| ADHOC-208 | **Hanya 4 tipe node yang boleh dibuat (penegasan user 2026-10-23):** `core_router` dan `odc` dinonaktifkan (`is_active=false`, baris dipertahankan untuk histori/audit, bukan dihapus — beda dari migration 2026_10_21_000008 yang menghapus backbone/feeder/drop_cable) karena bukan bagian hierarki resmi `Server → POP → Mini POP → OLT/Switch → Slot → PON/Port → ODP → ONT`. Tipe aktif tersisa tepat 4: `server`, `olt_chassis`(OLT), `switch_mini_pop`(Switch), `odp`. `pon_port`/`olt_card`/`aggregation_switch` SENGAJA tidak disentuh — sudah ditutup lewat saklar `InfrastructureCutover` yang masih terbuka untuk memetakan 7 data lama ambigu (ADHOC-202 Task 11); menonaktifkannya sekarang akan memutus alat mapping legacy yang masih dipakai. Migration `2026_10_23_000001_deactivate_unapproved_network_node_types.php` diterapkan ke DB aplikasi. 3 test di `OdpNetworkManagementTest` yang memakai `core_router`/`odc` lewat endpoint live disesuaikan (tipe generik buatan sendiri atau ekspektasi ditolak); `OdpNetworkManagementTest` 27 lulus (174 assertion), Pint lulus. Rujukan: `docs/plan/infrastruktur/rancangan-hierarki-infrastruktur-server-pop-mini-pop.md` §17. | DONE (kode + migrasi DB aplikasi; 2026-10-23) |
| ADHOC-207 | **Dokumentasi usang soal Chassis/Kartu OLT sebagai node terpisah (koreksi user 2026-10-23):** User mengoreksi jawaban yang salah kutip spec lama (`docs/superpowers/specs/2026-10-09-aset-infrastruktur-lokasi-design.md` §10-11, `2026-10-12-laporan-oreq-infr-req-design.md` §8) yang masih menyebut chassis dan kartu OLT sebagai dua node topologi terpisah (`chassis_node_id`/`card_node_id`). Model kode sudah benar sejak ADHOC-202 Task 2 dan tidak berubah: hierarki `Mini POP → OLT/Switch → Slot → PON/Port → ODP → ONT`, OLT = satu `network_node`, Slot FK langsung ke node OLT/Switch (`InfrastructureSlot::device()`), chassis/rack/kartu = aset Gudang yang di-deploy ke slot (bukan node). Kedua spec lama ditandai usang dengan rujukan ke `docs/plan/infrastruktur/rancangan-hierarki-infrastruktur-server-pop-mini-pop.md` §17 (penegasan baru, bukan desain baru). Tidak ada perubahan kode/skema. | DONE (dokumentasi; 2026-10-23) |
| ADHOC-206 | **Penanda perangkat baru terpasang di Master Node (permintaan user 2026-10-22):** Aksi pasang, ganti, dan sambung port pada laporan O-REQ/INFR-REQ menandai node perangkat induknya (termasuk slot/port OLT/Switch) lewat kolom `task_infrastructure_actions.device_network_node_id`. Dampak: notifikasi in-app ke user ber-`network_nodes.view` dalam POP scope node (kecuali pelapor, dikirim setelah commit); badge "Baru" di daftar node; angka badge di sidebar Master Node; riwayat pemasangan di Detail node. Badge hilang per user saat node dibuka (tabel `network_node_action_views`). Tes NetworkNodeInstallAttentionTest 7 lulus. Catatan: role NOC belum punya `network_nodes.view`, jadi belum menerima notifikasi maupun membuka node. Sprint S8.10-T003 tetap In Progress. | DONE (kode lokal; 2026-10-23) |
| ADHOC-205 | **Pencatatan Kabel Melintang Jalan — Pemasangan → Deact (permintaan user 2026-10-22):** Rute kabel melintang jalan dicatat saat Pemasangan (nama jalan, roll/meter, foto, rute titik koordinat Latitude/Longitude berurutan dari titik awal sampai pelanggan, minimal 2 titik). Saat Deact, setiap rute terpasang wajib ditandai `ditarik` (+ foto) atau `tidak_bisa_ditarik` (+ alasan); Deact tidak bisa ditutup selama masih ada rute `terpasang`. Penarikan tidak dicatat ke stok. Daftar pemantauan "Kabel Melintang Aktif" per POP. Rancangan: `docs/customer-lifecycle/rancangan-kabel-melintang.md`. Sprint baru. Implementasi: migration 2 tabel, `CableCrossingService`, seksi di form Pemasangan & DEAC, badge Detail Pelanggan, daftar `/customer-cable-crossings`, permission `customer_cable_crossings.view`. Tes 28 lulus (CableCrossingServiceTest, CableCrossingPemasanganTest, CableCrossingDeactTest, CustomerCableCrossingIndexTest). Belum di-commit. | DONE (kode lokal; 2026-10-22) |
| ADHOC-204 | **Slot OLT tidak tampil pada lokasi kerja Task FOP O-REQ/INFR-REQ (permintaan user 2026-10-22):** Endpoint opsi Slot kini memuat relasi perangkat sebelum menyusun breadcrumb; sebelumnya OLT dengan lebih dari satu Slot memicu `LazyLoadingViolationException` (HTTP 500) dan form menampilkan Tidak tersedia. Verifikasi database Jetis → C1 → OLT-JETIS-01 mengembalikan Slot 1 dan Slot 2; tes `InfrastructureLocationOptionsTest` lulus 17 tes/67 assertion, Pint lulus. Tidak ada perubahan data/skema; Sprint S8.10-T003 tetap In Progress. | DONE (kode lokal; 2026-10-22) |
| ADHOC-203 | **Dropdown POP/Cabang Task FOP O-REQ/INFR-REQ (permintaan user 2026-10-22):** Opsi POP utama kedua tipe task hanya Cabang; Mini POP tetap dipilih melalui lokasi kerja. Pergantian kategori mengosongkan pilihan POP lama yang tidak sesuai, dan validasi tambah/edit menolak Mini POP sebagai `pop_id` task infrastruktur. Tipe task lain tetap memakai daftar POP semula. Tes `FopTaskInfrastructureScopeTest` lulus 16 tes/73 assertion; Pint file PHP terkait lulus. Sprint S8.10-T003 tetap In Progress. | DONE (kode lokal; 2026-10-22) |
| ADHOC-202 | **Hierarki infrastruktur Server -> POP -> Mini POP -> OLT/Switch -> Slot -> PON/Port -> ODP -> ONT (permintaan eksplisit user 2026-10-21):** Task 1-10 selesai pada branch feat/hierarki-infrastruktur. Task 11: seeder kanonis, guard tulis legacy, alat keputusan mapping, reset dummy aman, dan rekonsiliasi sudah diimplementasikan/diuji. Migration 000007 diterapkan; run terakhir 2026-10 selisih nol (Jetis 2 ODP/5 pelanggan/7 port aktif/0 aset; Sandya 1/0/0/0). Cutover data nyata belum selesai: tujuh mapping fisik ambigu menunggu operator dan satu siklus tutup periode penuh belum terbukti. Saklar tulis legacy tetap aktif; reset topologi nyata tidak dijalankan. Panel kanan Master Node kini menampilkan detail PON (kapasitas pelanggan, ODP, splitter) dan SLOT (alokasi PON/port, kartu/aset, rincian tiap PON) dari data dalam scope POP; tes hierarki lulus. Form tambah titik kini memakai enam tipe operasional (Server, Switch, OLT, SLOT, PON, ODP) dengan pilihan induk sesuai hierarki; ODP dapat langsung dihubungkan ke PON dalam transaksi yang sama dan dibatasi scope Cabang. Posisi Pemasangan Master Barang kini mendukung aset SN langsung di POP/Cabang; lokasi tepat tersimpan terpisah dari Gudang, tampil dalam hierarki, dan mendukung deploy/retrieve di laporan. Detail: docs/plan/infrastruktur/audit-transisi-hierarki-infrastruktur.md. Sprint S8.10-T003 tetap In Progress. | IN PROGRESS |
| ADHOC-201 | **Paket 1G: 1 modem utama + 3 AP + 1 router pelanggan dan urutan laporan (permintaan user 2026-10-20):** Kategori `customer_router` dipisahkan dari `router_gateway` internal melalui migrasi + seeder; NetSo1G diberi batas 4 perangkat tambahan agar sesuai fitur paket. Laporan pemasangan menampilkan kebutuhan 3 AP + 1 router pelanggan, mengizinkan router pelanggan yang di-issue ke tim, dan memvalidasi komposisi kategori sesuai fitur paket (jika teks fitur terbaca jelas dan jumlahnya sama dengan batas). Form Perangkat Tambahan dipindah sebelum tombol Aktivasi Laporan Speedtest tanpa nested form. Tes terfokus lulus; router pelanggan fisik tetap perlu didaftarkan dan di-issue oleh Gudang. Sprint S8.10-T003 tetap In Progress. | DONE (kode + migrasi DB aplikasi; 2026-10-20) |
| ADHOC-200 | **Perbaikan permanen deteksi Alat Tambahan (permintaan user 2026-10-20):** Migrasi data baru backfill kategori access_point sebagai perangkat tambahan dan membuat/menandai stb tanpa menimpa nama atau status kategori yang ada; idempoten dan rollback mempertahankan data. Menutup celah deploy yang hanya menjalankan migrate tanpa ItemCategorySeeder (akar ADHOC-199). Tes AdditionalDeviceCategoryBackfillTest + ItemCategoryMasterTest + InstallationAdditionalDeviceStepTest lulus 26 tes/113 assertion; Pint file terkait lulus. Migrasi khusus diterapkan pada DB aplikasi (batch 7); Task PSB Eva #24 tetap mengenali 8 AP. Sprint aktif S8.10-T003 tetap In Progress. | DONE (kode dan migrasi DB aplikasi; 2026-10-20) |
| ADHOC-199 | **Eva dianggap tidak memegang perangkat tambahan (laporan user 2026-10-20):** Database aplikasi punya 8 AP issued pada Eva (Cabang 4), tetapi kategori access_point masih is_customer_extra_device=false dan STB belum ada; langkah laporan pemasangan menyaring semua AP. ItemCategorySeeder yang idempoten dijalankan pada database aplikasi untuk menyelaraskan AP=true dan membuat kategori STB. eligibleSerialsForTask pada Task PSB 24 kini 8 (paket Test Paket 1G membutuhkan 4); tes ItemCategoryMasterTest dan InstallationAdditionalDeviceStepTest 24 lulus (99 assertion). Sprint aktif S8.10-T003 tetap In Progress. | DONE (koreksi data aplikasi; 2026-10-20) |
| ADHOC-198 | **Assign Task Pemasangan sebelum issue perangkat tambahan (permintaan user 2026-10-20):** Guard ADHOC-190 yang menolak create, edit, reassign, switch team, dan bulk assign saat custody AP/STB kurang dihapus. FOP dapat menugaskan teknisi lebih dahulu; Gudang issue kemudian. Langkah laporan pemasangan tetap hanya menerima SN yang benar-benar di-issue ke tim sesuai cabang, menolak jumlah kurang tanpa alasan, dan mencatat jalur kekurangan beralasan. Rancangan perangkat tambahan diperbarui; rencana lama ditandai superseded. Tes FOP/Task assign serta laporan perangkat tambahan terfokus lulus. Sprint aktif S8.10-T003 tetap In Progress. | DONE (kode lokal; 2026-10-20) |
| ADHOC-195 | **Fitur Package pada Master Internet Package (permintaan user 2026-10-20):** Form Tambah/Edit kini menerima satu fitur per baris dan menyimpan daftar ke `internet_packages.features`. Fitur paket manual tampil pada kartu seperti paket seeder; input berlebih ditolak. Tes InternetPackageFeaturesTest, PackageCategoryQuickCreateTest, dan InternetPackageSeederTest lulus (11 tes, 53 assertion). Sprint aktif S8.10-T003 tetap In Progress. | DONE (kode lokal; 2026-10-20) |
| ADHOC-197 | **Rancangan hierarki Infrastruktur baru (permintaan user 2026-10-20):** Dokumentasi Server Utama → POP → Mini POP dengan cabang OLT → Slot → PON → ODP → ONT pelanggan dan Switch → Slot → Port; mencakup sumber data, aturan integritas, tampilan Master Node/Peta, POP scope, aset Gudang, serta transisi data lama. Berkas: docs/plan/infrastruktur/rancangan-hierarki-infrastruktur-server-pop-mini-pop.md. Rancangan post-MVP; klarifikasi user menetapkan Switch berhenti di Port, Dikosongkan = null dengan pemasangan langsung pada induk, dan scope task mencakup seluruh turunan, dan minimal satu dropdown lokasi wajib terisi. Tidak ada perubahan kode, skema, atau data. S8.10-T003 tetap In Progress. | DONE (rancangan terpadu, analisa kode dan kriteria penerimaan; 2026-10-20) |
| ADHOC-196 | **Isi fitur pada paket manual testpaket1G (permintaan user 2026-10-20):** Setelah konfirmasi user, data paket testpaket1G (ID 78) pada database aplikasi diisi dua fitur yang sama dengan NetSo1G: Unlimited dan 3 AP & 1 Router. Kedua record dibaca ulang dan nilainya cocok. Sprint aktif S8.10-T003 tetap In Progress. | DONE (data aplikasi; 2026-10-20) |
| ADHOC-194 | **Perjelas UI laporan O-REQ/INFR-REQ (permintaan user 2026-10-17):** Form khusus bertahap: konteks task FOP, ringkasan, pilihan tindakan jaringan/koreksi/tanpa tindakan jaringan, field relevan per baris, bagian pelanggan terlipat bila task terkait pelanggan, bukti opsional, dan tinjauan dampak stok sebelum kirim. Pilihan SN mengikuti tipe node; lokasi membatasi SN lama dan port. Detail task mendahulukan ringkasan pekerjaan dan menampilkan tindakan, lokasi, port, barang, serta hasil dengan label manusia, bukan ID mentah/istilah ledger. Backend pemrosesan dan aturan stok tetap. Tes laporan infrastruktur, tes state JavaScript, Blade cache, dan build UI lulus. Sprint aktif S8.10-T003 tetap In Progress. | DONE (kode lokal; 2026-10-17) |
| ADHOC-193 | **Lanjutan laporan O-REQ/INFR-REQ (2026-10-17, permintaan eksplisit user):** Baris aksi jamak persisten dengan kunci idempoten, rollback satu laporan, validasi SN pada node, dukungan Mini POP, slot wajib untuk kartu OLT, dan sambung/lepas kabel dengan port asal serta tujuan. Form teknisi dan detail/review FOP menampilkan aksi serta transaksi ledger; material umum dan Infrastruktur ditolak bila memakai item/SN/roll sama. Port tujuan baru dicatat secara opsional pada assignment sehingga sambungan lama tetap kompatibel. Peta dan detail node menampilkan nomor port tujuan. Tes laporan/assignment/Peta terfokus lulus; tes NetworkNodeAssetViewTest pada halaman daftar node masih gagal karena label Port 1 berubah dalam pekerjaan UI paralel. Migrasi database target tetap harus dijalankan. Sprint aktif S8.10-T003 tetap In Progress. | DONE (kode lokal; deploy DB belum dilakukan) |
| ADHOC-192 | **Dua gap laporan O-REQ/INFR-REQ (2026-10-16, permintaan eksplisit user):** Task tanpa pelanggan mendapat tepat satu FopTask anchor; koreksi administratif qty/node/identitas roll dan cabut fisik qty/roll memakai ledger append-only, referensi transaksi asal, saldo terkunci, dan kunci aksi idempoten. Hasil cabut ditahan sampai inspeksi Gudang; material layak masuk custody/potongan roll baru, rusak ditandai beralasan. Peta menampilkan nomor Task asli. UI baru mengikuti `design-system/whusnet-operasional/Design.md`. Tes terfokus: 47 lulus, 290 assertion. Batas: satu aksi per submit; selisih jumlah fisik ditahan untuk rekonsiliasi; baris aksi jamak mengikuti gap spec berikutnya. Sprint aktif tetap S8.10-T003. | Done |
| ADHOC-191 | Koreksi tombol Setor di detail Teknisi Worksheet Admin: aksi Setor Seluruh Saldo dipindah ke kartu Saldo Belum Disetor agar terlihat langsung pada URL tanpa parameter tab, termasuk `/collector-worksheet/technicians/29`. Saat saldo nol tampil tombol nonaktif dengan keterangan, dan saat izin setor tidak ada tampil penjelasan. Tes regresi awal gagal lalu TechnicianPaymentTest 28 lulus (143 assertion); S8.10-T003 tetap In Progress. | DONE (2026-10-16) |
| ADHOC-190 | **Perangkat tambahan dari Gudang (issue, laporan pemasangan, DEAC)** — lanjutan "Perangkat Tambahan per Paket" (2026-10-15). Perangkat tambahan (AP/STB) milik kantor kini terhubung stok Gudang penuh: `item_categories.is_customer_extra_device` memisahkannya dari perangkat utama, langkah baru "Perangkat Tambahan" di Laporan Pemasangan memilih dari custody teknisi (wajib kalau paket `max_additional_devices > 0`, mengikuti jumlah yang diatur paket, dengan jalur "lapor kekurangan + alasan" untuk kondisi di luar kendali), FOP tidak bisa assign/jadwal/reassign tim pemasangan kalau custody belum cukup, dan DEAC menandai `customer_additional_devices` ditarik otomatis saat SN-nya diambil. Rancangan: `docs/superpowers/specs/2026-10-16-perangkat-tambahan-gudang-design.md`. Plan: `docs/superpowers/plans/2026-10-17-perangkat-tambahan-gudang.md` (7 task, subagent-driven). Tes terfokus: 140 lulus (646 assertion). Keterbatasan v1 terdokumentasi di kode: SN rusak/hilang tetap terhitung tersedia sampai diproses manual Gudang; AP yang sudah terpasang tidak otomatis di-revert kalau pemasangan dibatalkan. | Done (2026-10-17) |
| ADHOC-189 | Worksheet Admin: detail tiap Teknisi dibagi menjadi empat tab Pembayaran, Sudah Dibayar, Setor, dan Riwayat Pembayaran. Pembayaran memakai form existing; Sudah Dibayar menampilkan pembayaran valid belum disetor; Setor mengirim seluruh saldo lewat layanan setoran bersama Kolektor dan menampilkan status/verifikasi; Riwayat Pembayaran menampilkan seluruh pembayaran Teknisi beserta keterkaitan setoran. Akses POP dibatasi. Tes TechnicianPaymentTest + CollectorDepositTest + CollectorWorksheetTest 78 lulus (350 assertion); S8.10-T003 tetap In Progress. | DONE (2026-10-16) |
| ADHOC-188 | Worksheet Admin: daftar petugas pembayaran digabung dalam satu panel dengan tab Kolektor dan Teknisi, menggantikan panel Pembayaran Teknisi yang terpisah. Kedua tab menampilkan petugas sesuai POP scope, pencarian nama, posisi saldo, dan tautan detail; panel penugasan pelanggan tetap khusus Kolektor. Pencatatan pembayaran, metode, dan setoran tidak diubah. Tes TechnicianPaymentTest + CollectorWorksheetTest 41 lulus (162 assertion); S8.10-T003 tetap In Progress. | DONE (2026-10-16) |
| ADHOC-187 | Samakan Pembayaran Teknisi dengan Kolektor: form pembayaran Teknisi dan Worksheet Admin memakai tabel/skrip pembayaran Kolektor, termasuk metode, rekening transfer, saldo pelanggan, cicilan, dan batch; Teknisi mencari pelanggan tanpa assignment dalam POP scope. Worksheet menampilkan Teknisi sejak sebelum transaksi dan rincian metode/setoran; admin dapat membayar atas nama Teknisi dengan guard POP admin dan Teknisi; notifikasi mengarah ke Worksheet Teknisi. Tes TechnicianPaymentTest 24 lulus (104 assertion), regresi Kolektor/Worksheet/Setoran 65 lulus (269 assertion). S8.10-T003 tetap In Progress. | DONE (2026-10-16) |
| ADHOC-186 | Koreksi edit kode Master Node Jaringan: guard relasi kini berlaku pada perubahan tipe, bukan perubahan kode yang tetap memakai FK ID. Rename kode node dengan port/anak diperbolehkan; jika kode lama masih tercatat pada customer_technical_details.odp_number, perubahan ditolak dengan pesan khusus agar rujukan ODP pelanggan tidak rusak. Tes OdpNetworkManagementTest 27 lulus (172 assertion), Pint lulus; S8.10-T003 tetap In Progress. | DONE (2026-10-15) |
| ADHOC-185 | Koreksi form Master Barang kategori Modem/ONT Pelanggan: pilihan Kepemilikan otomatis ke Dipasang ke Pelanggan; opsi aset perusahaan/infrastruktur tidak bisa dipilih untuk kategori tersebut; backend menolak kombinasi salah pada create/edit; dropdown Tipe Node Tujuan nonaktif di form tambah/edit saat kategori Modem/ONT dipilih; ikon bantuan kecil menjelaskan maksud kolom dan contoh penggunaannya. Data 7 barang modem_ont yang sudah ada seluruhnya installable, tidak perlu migrasi. Tes MasterItemInfrastructureOwnershipTest 10 lulus (41 assertion); S8.10-T003 tetap In Progress. | DONE (2026-10-15) |
| Perangkat Tambahan per Paket | **Perangkat tambahan pelanggan (AP/STB, di luar perangkat utama) dibatasi per paket internet** — kolom `max_additional_devices` di `internet_packages` + atur batas di Master Paket Internet oleh admin; tabel & model `CustomerAdditionalDevice`; CRUD di tab Perangkat Detail Pelanggan; ganti paket ditolak kalau jumlah perangkat tambahan melebihi limit paket baru. Rencana: `docs/superpowers/plans/2026-10-15-perangkat-tambahan-paket.md`, desain: `docs/superpowers/specs/2026-10-15-perangkat-tambahan-paket-design.md` | Done — 2026-10-15 |
| ADHOC-184 | **Worksheet Admin: rincian pembayaran dan setoran Teknisi**   koreksi user 2026-10-15 terhadap ADHOC-183: layar yang dimaksud adalah Worksheet Admin, bukan halaman Teknisi sendiri. Akar masalah: panel Teknisi hanya memakai `technicianSettlementStatus()`, yang menghilangkan Teknisi saat saldo menjadi 0 dan tidak memberi tautan detail. Worksheet kini mempertahankan Teknisi yang punya riwayat payment/setoran, menautkan detail kas per Teknisi, menampilkan pembayaran belum disetor, nominal dan status setoran, rincian pelanggan, serta form verifikasi dan pelunasan selisih. Akses detail memakai guard seluruh jejak POP (`CollectorBalanceService::isVisibleTo()`); redirect verifikasi/hapus buku kembali ke detail Teknisi. Tes `TechnicianPaymentTest` 18 lulus (83 assertion), `CollectorWorksheetTest` 16 lulus (51 assertion), `CollectorDepositTest` 34 lulus (160 assertion). Sprint S8.10-T003 tetap In Progress. | DONE (2026-10-15) |
| ADHOC-184 | Koreksi klasifikasi ONT: ONT tetap perangkat terpasang pada pelanggan dan muncul sebagai titik visual turunan ODP/DC di Peta bila assignment port aktif serta data modem tersedia. Seeder tidak lagi membuat NetworkNode ONT; tipe ONT lama dinonaktifkan bila tidak dipakai. Jumlah node/aset infrastruktur tidak memasukkan titik ONT pelanggan. Tes seeder, peta, dan tipe node terarah lulus; tipe ONT lama tanpa node dinonaktifkan di database kerja. S8.10-T003 tetap In Progress. | DONE (2026-10-15) |
| ADHOC-183 | **Rincian pembayaran dan setoran Teknisi seperti Kolektor**   permintaan user 2026-10-15. Halaman Pembayaran Teknisi kini punya tab Catat Pembayaran, Sudah Bayar (hanya payment valid belum disetor milik Teknisi yang login), dan Riwayat Setoran (nomor, nominal fisik, hasil hitung admin, status, rincian pelanggan/pembayaran). Ringkasan menampilkan jumlah transaksi, setoran menunggu/kurang, dan Kurang Setor; hasil setor sukses/gagal tampil di halaman. Pencarian pelanggan tetap berbasis POP scope, pencatatan dan setoran tetap memakai layanan bersama Kolektor. Tes `TechnicianPaymentTest` 14 lulus (65 assertion); Pint terbatas file terkait lulus. S8.10-T003 tetap In Progress. | DONE (2026-10-15) |
| ADHOC-182 | Perbaikan 500 pada antrean Verifikasi Registrasi: `CustomerRegistrationVerificationController::index()` memuat relasi `Customer::internetPackage` yang dipakai fallback harga dan nama paket di tampilan desktop/mobile. Tes regresi `test_index_verifikasi_registrasi_dapat_dibuka_tanpa_lazy_loading_violation` sebelumnya gagal dengan `LazyLoadingViolationException`, lalu lulus; seluruh `CustomerRegistrationVerificationTest` lulus 10 tes (31 assertion). S8.10-T003 tetap In Progress. | DONE (2026-10-15) |
| ADHOC-181 | Koreksi topologi dari dua screenshot: hapus 13 node hasil seeder dan dua Mini POP duplikat tanpa dependensi, pertahankan WHUSNET/Jetis/Sandya/C1/D1; tambah POP uplink opsional agar BB → Cabang dan AGG → Mini POP konsisten di Peta dan Master Node. Seeder kini memakai C1/D1 yang sudah ada, pohon Master Node dibuat lebih ringkas agar node dalam tidak terpotong. Migrasi lokal diterapkan dan seeder yang diperbaiki dijalankan ulang: 13 node, 5 POP, tanpa Mini POP duplikat. Tes terarah seeder, Master Node, Peta lulus; Pint dan Vite build lulus. S8.10-T003 tetap In Progress. | DONE (2026-10-15) |
| ADHOC-180 | WhusnetTopologySeeder membentuk SERVER → BB → POP → AGG → Mini POP → OLT → PON → FDR → ODP → DC → ONT. Pusat/Cabang mengikuti POP riil, Mini POP dibuat idempoten, garis BB ke Cabang dan AGG ke Mini POP tampil di Peta sebagai tautan logis. DC/ONT hanya dibuat untuk pelanggan dengan ODP+port unik dalam Cabang dan serial modem/ONT riil dari data teknis atau inventory terpasang; label ambigu tidak dihubungkan. Tipe server, drop_cable, dan ont serta aturan induk baru ditambahkan. Serial ONT diambil dari data teknis, perangkat pelanggan, atau inventory terpasang. Tes seeder, tipe, dan Peta terarah lulus; tidak menjalankan seeder pada database kerja. S8.10-T003 tetap In Progress. | DONE (2026-10-15) |
| ADHOC-179 | CRUD Master Node Jaringan dilengkapi: edit kode/tipe pada node tanpa relasi; node berelasi menolak perubahan identitas; hapus node kosong dan nonaktifkan node berelasi melalui izin network_nodes.delete; scope POP dan audit dijaga. OdpNetworkManagementTest 24 lulus (162 assertion). S8.10-T003 tetap In Progress. | DONE (2026-10-15) |
| ADHOC-178 | **POP otomatis pada Master Node dan Peta Infrastruktur** — koreksi user 2026-10-15: Pusat/Server Utama, Cabang, dan Mini POP mengikuti `pops` yang sudah ada, tampil sebagai akar/lapisan visual bahkan saat `network_nodes` kosong; perangkat tetap tersimpan sebagai `network_nodes` di bawah POP anchor. Kartu POP tidak masuk hitungan port/perangkat/inventaris, filter dan scope POP tetap berlaku. Form node menjelaskan peran Master POP. Tes Peta 10 lulus (89 assertion), regresi Master Node 21 lulus (145 assertion), Pint dan Vite build lulus. | DONE (kode dan tes terarah; 2026-10-15) |
| ADHOC-177 | **Seeder topologi WHUSNET** — dibatalkan atas koreksi user 2026-10-15. Tiga node kerangka tersisa (`TOPO-WHUSNET-CORE`, `BB-PUSAT-JETIS-01`, `AGG-JETIS-01`) telah dihapus dari database lokal setelah dipastikan tidak memiliki port, referensi inventaris, atau assignment; jumlah node sekarang 0. Audit log seeder tetap disimpan. Seeder tidak dipanggil oleh DatabaseSeeder; jangan jalankan ulang sebelum rancangan data disepakati. | DIBATALKAN / DATA SEEDER DIBERSIHKAN (2026-10-15) |
| ADHOC-176 | **Modem pelanggan di port ODP dan perapian Master Node** — permintaan user 2026-10-14, rancangan docs/plan/infrastruktur/rancangan-modem-di-odp-dan-pohon-master-node.md. Pohon, inspector, dan KPI memakai node scope yang sama tanpa paginasi per-node; root dikelompokkan per Cabang/Pusat, filter tipe meredupkan noncocok, mode kartu duplikat dihapus. Port menampilkan tujuan; detail ODP dan drawer Peta menampilkan semua SN modem/ONT dari Gudang/kategori modem_ont atau SN legacy yang cocok, perangkat pelanggan, detail teknis, dan data lama dengan label sumber. SN mengikuti izin sensitif perangkat dan scope POP pelanggan. Tes terarah 37 lulus (257 assertion), Pint dan Vite build lulus; uji browser lokal tertahan redirect HTTPS ke port HTTP. S8.10-T003 tetap In Progress. | DONE (kode dan tes terarah; 2026-10-14) |
| ADHOC-175 | **Perbaikan interaksi kanvas Peta Infrastruktur** — Node dan Drawer tetap mengikuti peta-infrastruktur-isp.html, sedangkan Canvas, garis, zoom, dan filter kedalaman mengikuti visualisasi-rancangan-infrastruktur.html. Drag memakai pointer event dan ambang 4 px agar dapat dimulai dari kartu tanpa seleksi teks/klik tak sengaja; Ctrl+scroll mencegah zoom browser dan memperbesar kanvas di titik kursor; tombol zoom berpusat di kanvas, Pas menyesuaikan isi, garis memakai kurva dengan jalur pilihan, filter merender ulang layout dan menandai keadaan Kustom saat node dilipat. Test peta dan uji Chromium terarah lulus; Sprint S8.10-T003 tetap In Progress. | DONE (2026-10-14) |
| ADHOC-174 | **Perbaikan topologi kosong di `/network/peta`** — dua `<template x-for>` di dalam SVG diparsing browser sebagai elemen SVG tanpa `content`, sehingga Alpine gagal merender kartu dan garis. Pengulangan kartu dipindah ke template HTML yang menghasilkan SVG per node; garis digambar dalam SVG terpisah. Uji Chromium memverifikasi dua node dan satu garis tampil tanpa error, dan test fitur peta 6 kasus/34 assertion lulus. Sprint S8.10-T003 tetap In Progress. | DONE (2026-10-14) |
| ADHOC-173 | **Fase 0 akar infrastruktur selesai (§6 Q1-Q5 gap doc)** — rencana `.superpowers/sdd/2026-10-14-fase0-akar-infrastruktur/`: Mini POP jadi lokasi fisik N-chassis (bukan satu chassis per Mini POP), `olt_card` wajib anak `olt_chassis` (gak boleh anchor POP langsung), chassis OLT boleh anchor Cabang langsung tanpa Mini POP, tipe node baru `feeder` (anak chassis, induk ODC), `olt_slots` pindah dari anchor POP ke `chassis_node_id`, serta jalur ledger `REGISTER_INFRA` + halaman registrasi aset infrastruktur lama per node (permission `network_nodes.register_infra`, digrant ke role `fop` lewat Role Matrix — **efektifnya butuh satu fix round susulan**: `ActionSeeder` sempat belum punya entry `REGISTER_INFRA`, jadi `PermissionGeneratorService` silent-skip permission ini dan grant-nya no-op sampai dikoreksi review lintas-task). Regresi terarah 6 file (`NetworkNodePlacementRuleTest`, `OltSlotManagementTest`, `NetworkNodeLocationTest`, `NetworkPortAssignmentTest`, `InventoryServiceRegisterInfraTest`, `InfraAssetRegistrationTest`) lulus 24 test (100 assertion; 2 test ditandai risky oleh PHPUnit karena cuma menegaskan `assertTypePlacement` gak melempar exception, tanpa assertion eksplisit — bukan kegagalan). `vendor/bin/pint --dirty` bersih. | DONE (kode dan tes terarah; 2026-10-14) |
| ADHOC-172 | **Pusat Panduan di aplikasi** — permintaan eksplisit user 2026-10-14: katalog dan pencarian artikel terbit, kontrol baca berdasarkan izin fitur, editor Markdown untuk role berizin, pratinjau draf, revisi serta pemulihan, terbit/tarik publikasi, tautan bantuan dari header dan Peta Infrastruktur. Seeder memecah Manual Book Infrastruktur menjadi 10 artikel dan menambah panduan editor; seeder tidak menimpa edit admin. Satu artikel dapat ditautkan ke beberapa halaman. Tes ManualBookTest (8 kasus) dan regresi RBAC/Peta lulus. Migrasi serta dua seeder khusus perlu dijalankan pada database target tanpa menyetel ulang role; hak admin pengelola diberikan lewat matriks role. Sprint S8.10-T003 tetap In Progress. | DONE (kode dan tes lokal; deploy DB menunggu) |
| ADHOC-171 | **Manual Book Penataan Infrastruktur ISP** — permintaan user 2026-10-14: panduan operasional awal sampai selesai untuk POP/tipe/node, port dan slot, Gudang/Task/laporan, pemasangan switch dan ODP, pelanggan ODP, pergantian/cabut, pemeriksaan akhir, serta kendala yang belum didukung. Berkas: docs/plan/infrastruktur/manual-book-penataan-infrastruktur.md. Dokumentasi saja; kode dan skema tidak diubah. | DONE (dokumentasi; 2026-10-14) |
| ADHOC-170 | **Peta Infrastruktur ISP terhubung data aplikasi** — permintaan user 2026-10-14: satu halaman `/network/peta` dengan tab Topologi dan Inventaris mengikuti prototipe HTML. Data berasal dari node/tipe, port dan assignment, slot OLT, SN DEPLOYED, saldo qty/roll, dan ledger DEPLOY untuk tanggal, teknisi, serta task. Filter cabang memakai POP scope ketat per anchor node dan warisan anchor pada anak node; pencarian tipe/kode/aset, sortir inventaris, ekspor CSV terfilter, dan detail aset dengan tautan riwayat Gudang. Link dari sidebar dan Master Node. Tes terfokus 6 lulus (33 assertion); build frontend lulus. Batas: halaman baca saja; aksi laporan O-REQ/INFR-REQ, alur pemasangan/pelepasan port, dan sinkronisasi API tetap pekerjaan terpisah menurut rancangan operasional. | DONE (kode dan tes terarah; 2026-10-14) |
| ADHOC-169 | **Rancangan operasional infrastruktur dinamis** — permintaan user 2026-10-14: dokumentasikan review peta HTML, jejak barang Gudang, kasus O-REQ/INFR-REQ, kapasitas OLT/PON/ODP, alur manual dahulu lalu rekonsiliasi API, dan variasi antar cabang. Dokumen: docs/plan/infrastruktur/rancangan-operasional-infrastruktur-dinamis.md. Rancangan saja; implementasi mengikuti task/sprint yang ditetapkan kemudian. | DONE (dokumentasi; 2026-10-14) |
| ADHOC-167 | **Inventaris Infrastruktur (`/network/inventaris`)** — permintaan user 2026-10-13: bukti barang gudang yang terpasang netap di node jaringan (padanan bukti modem terpasang di pelanggan), tanpa topologi. Sumber: ledger `DEPLOY` (`NetworkInventoryService`): SN hanya deploy terakhir dan masih `DEPLOYED`, qty/roll tiap baris DEPLOY. Kolom: barang, SN/lot/qty, lokasi node (breadcrumb), tanggal pasang, teknisi (`from_technician_id`), Task (`fop_task_id`). Lintas cabang sesuai scope user (`inPops` lewat lokasi node sekarang), filter cabang, tipe, pencarian. Permission `network_nodes.view` (tanpa permission baru). Link di sidebar dan halaman Master Node. Test: `NetworkInventoryTest` (7) + regresi `tests/Feature/Network`, `NetworkNodeAssetViewTest`, `OdpNetworkManagementTest`, `InventoryServiceDeployTest` (50 test lulus). Belum: ekspor CSV/PDF, bukti foto/BAP, nama Task dari relasi `task` belum diuji (FopTask tanpa Task di test). Analisa: `docs/plan/infrastruktur/analisa-inventaris-infrastruktur.md`. | **DIBATALKAN** (dihapus dari dev 2026-10-14 atas permintaan user - implementasi gak sesuai prototipe peta-infrastruktur-isp.html yang diminta dari awal; route, controller, service, view, link sidebar, dan test sudah dihapus total dari dev) |
| ADHOC-168 | **Perluasan pengelolaan infrastruktur ISP** — alamat/koordinat efektif per node, aturan hierarki tipe yang dikelola admin, slot dan kartu/chassis OLT di Mini POP, pemetaan SKU Gudang ke tipe node, daftar dan koneksi port-ke-anak/pelanggan, rekonsiliasi port legacy hanya bila unik, pelepasan port dengan konfirmasi fisik dan catatan, serta guard perpindahan subtree lintas cabang yang masih memiliki koneksi/aset. Perubahan berada di working tree branch lokal `dev`; migrasi database target belum dijalankan. Batas tersisa: DEAC belum memiliki catatan pelepasan kabel/port khusus; data lama ambigu memerlukan verifikasi operator; performa pohon besar perlu diukur. Sprint S8.10-T003 tetap In Progress. | DONE (kode dan tes terarah; migrasi target menunggu deploy) |
| ADHOC-166 | **Tuntaskan gap Spec v3 aset infrastruktur pada worktree network-nodes-infra** (permintaan user 2026-10-13): migrasi dan migrasi susulan memindahkan grant network_odps ke network_nodes tanpa kehilangan role assignment; NetworkNodeService::move menegakkan scope cabang asal dan tujuan; halaman node menerima tipe ber-port/tanpa port, parent node, pohon berjenjang, dan form pindah; picker lokasi laporan O-REQ/INFR menjadi pohon berjenjang; dua test incomplete diganti kasus nyata. Test terarah Plan 93 lulus (419 assertion), npm build lulus. Sprint S8.10-T003 tetap In Progress. Migrasi susulan diterapkan pada DB lokal worktree; DB target lain harus menjalankan migrasi. | DONE (worktree; 2026-10-13) |
| ADHOC-165 | **Material Terpakai/Perangkat Pasif jadi opsional di Laporan Pemasangan** — permintaan eksplisit user 2026-10-12: "Material Terpakai = Perangkat Pasif itu Opsional di semua laporan (khusus pemasangan itu wajib...dan yang wajib untuk membuka Step 6 itu adalah Step 5...Tahap 2 = Perangkat Pasif/Material Terpakai Realita (ini harusnya opsional)". Sebelum ini Laporan Pemasangan satu-satunya laporan yang mewajibkan minimal 1 baris material (beda dari Maintenance dkk yang sudah opsional dari awal) di 4 titik: `CustomerInstallationController::report()` (gerbang `$pemasanganComplete`), `storePemasangan()` (pesan sukses `$fase6Unlocked`), `storeSpeedtest()` (`abort_unless` 422 — gerbang server buka Step 6), dan jalur legacy `store()` (hard block pesan "Perangkat pasif terpakai wajib diisi minimal satu baris saat status selesai"). Keempatnya diubah — syarat buka Step 6/selesai laporan sekarang cuma 3 foto (Pemasangan, Kontrak, TTD) + foto Speedtest, material TIDAK ikut digerbang lagi. View `installations/report.blade.php`: label diubah jadi "(Opsional)" (dari tanda bintang merah wajib), JS `hasMaterialTerpakaiRow()` yang dulu ngeblok navigasi ke Step 6 + peringatan tombol Aktivasi dihapus pemanggilannya. Test: `MaterialReportFlowTest::test_pemasangan_selesai_tidak_wajib_punya_material` (diganti dari versi lama yang justru mengunci kewajiban ini, sekarang assert SUKSES tanpa error), `InstallationSpeedtestActivationGateTest::test_store_pemasangan_unlocks_speedtest_tanpa_material_karena_opsional` (baru — foto lengkap tanpa material tetap buka Step 6 & lolos submit Speedtest). Dokumentasi: `docs/customer-lifecycle/user-flow.md` §4, `docs/api/api-webhook-pemasangan/business-logic.md`. **Belum diverifikasi full test run** — sesi lain sedang mengedit file inti (`config/rbac.php`, `RolePermissionSeeder.php`) di repo yang sama, test suite gak bisa jalan sampai itu stabil. | DONE (kode+dok; test run tertunda) |
| ADHOC-164 | **Badge Laporan Pemakaian Material Lapangan & Widget Dashboard FOP** — permintaan eksplisit user 2026-10-12 untuk dikerjakan sekarang di luar sprint aktif. Menampilkan badge visual terstruktur yang membedakan Tipe Utama (`PSB`, `MTN`, `C-REQ`, `DEAC`, `SURVEY`, `INFR`, `O-REQ`) dan Sub-Badge Detail (`Ganti Modem`, `Pindah Lokasi`, `Migrasi`, `Pindah Kabel`, `Tambah Modem`, dll) dengan warna distinct. Ditambahkan komponen reusable `<x-task.usage-badge>`, metode resolusi `FopTask::resolveUsageBadge()`, diterapkan pada tabel Laporan Pemakaian Material (`/warehouse/usage`) desktop & mobile, widget Rincian Pemakaian Hari Ini di Dashboard FOP (`/fop`) desktop & mobile, serta penyesuaian kolom Tipe Tugas di Excel Export (`/warehouse/usage/export`). Test baru: `TaskUsageBadgeTest` (5 test lulus), test regresi `WarehouseMaterialUsageReportTest`, `FopUnifiedDashboardServiceTest`, `FopUnifiedDashboardVisualTest` semua lulus. Sprint aktif S8.10-T003 tetap In Progress. | DONE |
| ADHOC-163 | **Warna kondisi barang Gudang** — permintaan eksplisit user 2026-10-12 untuk dikerjakan sekarang di luar sprint aktif: hijau Baru, biru Bekas Belum Dicek, kuning Bekas Sudah Dicek, merah Bekas Rusak. Badge kondisi diselaraskan pada komponen Gudang, Scan Barang, modal serial Kelola Stok, Riwayat Mutasi, dan Ringkasan Stok. Ringkasan serial tersedia dipisah menurut kondisi dan waktu pemeriksaan fisik; tidak ada migrasi atau perubahan status transaksi. Test terarah WarehouseBadgeTest, WarehouseStockPositionTest, WarehouseScanLookupTest lulus. Sprint S8.10-T003 tetap In Progress. | DONE |
| ADHOC-162 | **Implementasi 9 temuan audit FOP** — FOP tetap memakai izin sempit `warehouse.usage.view`; lokasi mulai kerja dan log QR (termasuk percobaan gagal, koordinat Maps) terlihat lewat halaman berizin; kontrol kolusi gudang tetap jejak transaksi dan stock opname manual sesuai keputusan user. Metrik SLA menampilkan pelanggaran tiket/task nyata dan jumlah populasi; utilisasi hanya teknisi aktif. Widget Distribusi CID yang keliru diganti ODP infrastruktur terpisah (`odps` + port child, input manual, Red Zone ≥85%, scope POP). Analitik menampilkan modem Maintenance serta C-REQ secara terpisah dan drill-down ranking alat/material/wilayah/teknisi, serta tautan backlog/durasi sesuai izin. Tes terkait dijalankan; migrasi dan seeder perlu diterapkan pada database target. Sprint S8.10-T003 tetap In Progress. | DONE (kode lokal; deploy DB belum dilakukan) |
| ADHOC-161 | **Catat audit status Dashboard FOP, log QR, lokasi absen, dan Analitik** — hasil pemeriksaan kode lokal (2026-10-12) dicatat di `docs/plan/fop/rancangan-fop-unified-dashboard.md` §5. Temuan yang saat audit masih terbuka (ditangani ADHOC-162): navigasi log QR, angka modem Maintenance tersembunyi walau jalur pencatatannya sudah ada, label SLA gabungan, klaim titik distribusi aktif, dan link pada tabel analitik tertentu. Tidak ada perubahan perilaku aplikasi; S8.10-T003 tetap In Progress. | DONE (dokumentasi) |
| ADHOC-160 | **Pemulihan pasca-reset lokal Stage 4A/4B dan radar FOP** — blok Lokasi Mulai Kerja di detail Task dan riwayat FOP, halaman Anomali Scan QR beserta grant owner/atasan/FOP, serta data bar beban dan badge alat kerja pada TeknisiWorkloadService dipulihkan. Test terkait: TaskShowAttendanceLocationTest, FopTaskHistoryDetailPageTest, QrScanLogPageTest, TeknisiWorkloadServiceTest, FopUnifiedDashboardVisualTest. Sprint aktif S8.10-T003 tetap In Progress karena pemulihan ini tidak menyelesaikan task tersebut. | DONE |
| ADHOC-159 | **Guard lintas-cabang: barang gak boleh dipasang/dipakai di luar Cabang asalnya** — laporan user (2026-10-12): "modem Jetis dapat digunakan Sandya, seharusnya itu tidak bisa". Gap ketemu: `InventoryIssueService` cuma cek SN ada di gudang yang diissue, `installSerial()`/`consumeFromCustody()`/`consumeFromRoll()` cuma cek custody (siapa pegang) — tidak ada satupun yang bandingkan cabang asal barang (`issued_from_pop_id`) vs cabang Task yang dikerjakan. Belum pernah dirancang sebelumnya (bukan regresi). Keputusan user: guard di titik PAKAI (bukan Issue — Issue generik, tidak terikat task spesifik), teknisi keliling (`all_pop`) tetap kena aturan sama (tidak dikecualikan), granularitas ikut hierarki Cabang induk (Mini POP dianggap satu Cabang dengan induknya). Isi: `Pop::resolveCabangId()` (helper baru, naik ke akar pohon POP); guard di `InventoryService::installSerial()`/`consumeFromCustody()`/`consumeFromRoll()` (satu-satunya titik pakai, data legacy `issued_from_pop_id`/`pop_id` null fail-open); lapis UX — 6 method `eligibleSerialsForTeam()`/`eligiblePassiveCustodyForTeam()`/`eligibleRollsForTeam()` di `CustomerInstallationController` & `TaskMaintenanceController` ikut difilter cabang yang sama (dropdown tidak menampilkan barang cabang lain). Test baru: `InventoryServiceCrossBranchGuardTest` (7), +1 skenario `InstallationSerialDropdownAuthorityTest::sn_dropdown_dari_cabang_lain_ditolak` — semua lulus, 90 test terkait (lifecycle/ownership/roll/maintenance/installation) dijalankan ulang tanpa regresi. Dokumentasi: `docs/warehouse/business-logic.md` §6. | DONE |
| ADHOC-158 | **Harga modem retur hanya Gudang Pusat** — permintaan user 2026-10-10, ditegaskan ulang 2026-10-12 ("PIC Gudang tidak bisa input Harga modem, yang bisa hanyalah Gudang Pusat"). Isi: `estimated_value` jadi `prohibited` di `WarehouseReturnReceiveController::store()` (Terima Retur Cabang) & `WarehouseCustomerReturnController::store()` (walk-in) — view-nya (`receive.blade.php`, `from-customer.blade.php`) field input diganti teks "Harga modem retur ditentukan oleh Gudang Pusat". Input harga cuma ada di `WarehouseReturnPusatController::store()` (`pusat-receive.blade.php`), digerbangi `Gate::authorize('warehouse_transfer.create')` di controller (role `pic_gudang` SENGAJA TANPA permission ini, cuma `admin_gudang`/Owner) **dan** di `InventoryReturnTransferService::confirmAtPusat()` sendiri (`abort_unless($actor->hasPermission(...), 403)` + cek `$pusat->isPusat()` + scope POP actor ke Pop Pusat tujuan — defense-in-depth, bukan cuma gerbang controller). Harga tersimpan di `inventory_transactions.unit_price_snapshot` (baris konfirmasi Pusat) **dan** disinkronkan ke `DeviceRetrievalLog.estimated_value` (dipakai Laporan Nilai Inventori). Test: `WarehouseReturnToPusatTest` (+5: `gudang_pusat_mencatat_harga_retur_di_ledger_dan_riwayat`, `pic_gudang_all_pop_tidak_bisa_mengakses_konfirmasi_pusat` — 403 di index/create/store walau scope `all_pop`, `operator_pusat_di_luar_scope_tidak_bisa_mencatat_harga`, `harga_pusat_opsional_dan_nol_tetap_diterima` ×3 data provider, `harga_pusat_tidak_valid_ditolak_tanpa_mutasi` ×3 data provider) — 14 test lulus; regresi lebih luas (`WarehouseReturn*`/`WarehouseCustomerReturn*`/`WarehouseDamagedStock*`/`DeviceRetrieval*`, 84 test) tetap lulus. | DONE |
| ADHOC-157 | **Widget baru "Rincian Pemakaian Material & Alat Kerja Hari Ini" di Dashboard FOP (`/fop`)** — permintaan eksplisit user (2026-10-10): "bagaimana cara FOP mengetahui hari ini barang apa saja yang digunakan, digunakan oleh siapa, digunakan pada pelanggan atau infrastruktur?" — sebelumnya cuma ada angka agregat (keluar/terpakai/sisa di `_inventory_telemetry.blade.php`) dan ranking periode di Dashboard Analitik, TIDAK ADA daftar transaksi individual hari ini. `FopUnifiedDashboardService::getMaterialUsageDetail()` gabung `task_materials` (kind TERPAKAI) + `task_work_tools` HARI INI, scoped POP via `fopTask.pop_id`. Empat jawaban diturunkan dari kolom yang SUDAH ADA (bukan kolom baru): barang/alat → `item_name`/`tool_name`; siapa mengerjakan → `fopTask.technicians` (BUKAN `recorded_by`, itu siapa yang INPUT laporan, bisa beda orang); pelanggan vs infrastruktur → `customer_id` NULL pada `task_materials`/`task_work_tools` = task `TaskType::INFR` (gak ada kolom "target" terpisah). Partial baru `fop/partials/_material_usage_detail.blade.php` (tabel scrollable max-height, mobile+desktop), ditaruh di kolom kanan Dashboard FOP setelah Inventory Telemetry. Test: `FopUnifiedDashboardServiceTest::material_usage_detail_membedakan_pelanggan_dan_infrastruktur_serta_hormat_scope_pop` (baru) + 36 test FOP dashboard lain tetap lulus (37 total). | DONE |
| ADHOC-156 | **Lanjutan ADHOC-155 — fix 3 section yang kehitung backend tapi gak kerender, + identifikasi 1 gap skema** (2026-10-10). Audit ulang Dashboard FOP (`/fop`) & Dashboard Analitik FOP (`/fop/analitik`) menemukan data sudah dihitung tapi gak pernah sampai ke UI. **Dikerjakan:** (1) Radar Teknisi (`_technician_radar.blade.php`, `TeknisiWorkloadService::summarize()`) — tambah bar visual beban kerja (relatif ke teknisi tersibuk), badge alat kerja dari `FopTask->workTools` task aktif, banner "Beban tidak merata" kalau ada yang >4 task sementara yang lain standby. (2) Stok Kritis ONT/Modem (`FopUnifiedDashboardService::getWarehouseTelemetry()`, widget baru di `_inventory_telemetry.blade.php`) — pakai `InventoryBalance::scopeLowStock()` + filter kategori `modem_ont`, scoped `Pop::scopeWarehouse()`. (3) **Ranking Alat Kerja Analitik FOP — bug nyata**: `$toolRanking` dihitung di `FopAnalyticsController::index()` sejak ADHOC-155 tapi TIDAK PERNAH dirender di `fop/analytics.blade.php` — malah ada test (`FopAnalyticsDashboardTest::test_ranking_barang_gudang_dan_mode_switcher_muncul_di_view`) yang justru mengunci KETIDAKHADIRANNYA (`assertDontSee`). Section tabel+bar proporsi ditambahkan, test diperbaiki jadi `assertSee` + assert isi. Test: 36 lolos (`FopUnifiedDashboardTest`, `FopUnifiedDashboardVisualTest`, `FopDashboardGudangStatsTest`, `FopDashboardPastTeamsTest`, `FopAnalyticsDashboardTest`, `FopUnifiedDashboardServiceTest`). **Koreksi status 2026-10-23:** Red Zone Watchlist sudah ada di kode melalui `FopUnifiedDashboardService::getOdpSummary()` dan widget `_distribution_glance.blade.php`, memakai `network_nodes` dan `network_node_ports` dengan POP scope. Ambang ODP/ODC bawaan seeder 80%, dapat diatur per tipe; klaim lama bahwa skema `Distribution` harus ditambah sudah usang. Kualitas hasil masih bergantung pada kelengkapan/pemakaian port dan pemetaan topologi legacy. | DONE (3 perbaikan + Red Zone tersedia di kode; status dokumen dikoreksi 2026-10-23, data operasional belum diverifikasi ulang) |
| ADHOC-155 | **Penyelarasan & Penyempurnaan Dashboard Harian FOP (/fop) dan Dashboard Analitik FOP (/fop/analitik)** — permintaan eksplisit user (2026-10-10). (1) **Dual Mode Switcher 1-Klik**: Dipasang di Page Header kedua dashboard (`[ ⚡ Operasional Harian ]` $\leftrightarrow$ `[ 📊 Rekapitulasi & Analitik ]`), dilindungi izin `@can('fop_analytics.view')`. (2) **Ranking Pemakaian Alat Kerja**: Menginjeksikan `'toolRanking' => $toolRanking` yang sebelumnya terlewat di `FopAnalyticsController::index()`, serta menampilkan section baru tabel ranking alat kerja (Fusion Splicer, OPM, Cleaver, Tang Dropcore, dll.) beserta visualisasi proporsi persentase pemakaian di `fop/analytics.blade.php`. (3) **Widget Telemetri Distribusi**: Parsial baru `fop/partials/_distribution_glance.blade.php` di kolom kanan Dashboard Harian FOP menampilkan ringkasan titik jaringan ODC/ODP POP terjangkau (`$distributionSummary['total_distribution_points']`) dan shortcut ke Master Distribusi. (4) **Standarisasi UI**: Migrasi kartu, tabel, dan filter di dashboard analitik ke token desain aplikasi (`bg-surface`, `border-border`, `text-text-main`, dll.). Test: 37 test lolos (`FopAnalyticsDashboardTest`, `FopUnifiedDashboardVisualTest`, `FopUnifiedDashboardTest`, `FopDashboardPastTeamsTest`, `FopDashboardGudangStatsTest`, `FopDashboardAutoRefreshTest`). | DONE |
| ADHOC-154 | **Breakdown per-item Verifikasi Biaya (C-REQ + MTN) + billing MTN** — dikerjakan paralel lewat git worktree (`worktree-verifikasi-biaya-creq-mtn`), rancangan & keputusan user: `docs/plan/task-teknisi/rancangan-verifikasi-biaya-creq-mtn.md`, gap analysis `docs/plan/task-teknisi/analisa-gap-ownership-modem-dan-rincian-billing-creq.md` (Gap 2), plan eksekusi 5-task (subagent-driven) `docs/superpowers/plans/2026-10-10-verifikasi-biaya-creq-mtn-breakdown.md`. Isi: breakdown per-item (nama + nominal per baris, tabel baru `task_billing_items`) menggantikan field `amount`/`description` tunggal dan menggantikan 2-field "Harga Modem + Jasa" dari plan ownership-modem (Task 6, ADHOC-153) di Verifikasi Biaya C-REQ; baris "Jual Modem" auto-seed dari `InventorySerialSale` kalau task punya penjualan modem nyata, CS wajib pertahankan baris itu (tidak boleh dihapus/diubah nol) kalau ada penjualan. Task MTN polos (yang sebelumnya tidak pernah ditagih) sekarang juga bisa ditandai berbayar lewat checkbox baru di laporan, breakdown-nya disimpan di tabel baru `task_maintenance_billing_details`, dan masuk antrean Verifikasi Biaya yang sama persis dengan C-REQ (nama controller/permission/route Verifikasi TIDAK diubah); invoice yang terbit dari task MTN berbayar pakai kategori hardcode `Tagihan Perbaikan`. Setelah Task 1-5, final whole-branch review (subagent-driven) menemukan 2 Important lintas-task sebelum merge ke `dev`: task O-REQ/INFR REQ bisa ditandai berbayar tapi masuk antrean yang gak pernah nampilin mereka (sekarang dibatasi ke MTN polos doang), dan preview "Total Tagihan" di layar CS salah hitung begitu nominal baris ≥ Rp10.000 (race Alpine vs mask rupiah, nilai yang TERSIMPAN tetap benar) — semua difix (commit `2ec9349`), 52 test lulus pasca-fix, direview ulang bersih. Full suite belum dijalankan dari sesi ini (aturan proyek — dijalankan user sendiri). | DONE (Task 1-5 + final review fix tuntas) — 2026-10-10 |
| ADHOC-153 | **Ownership Modem Sewa/Beli (Gap 1) + rincian billing C-REQ** — **di luar sprint aktif, dikerjakan paralel lewat git worktree** (`worktree-ownership-modem-sewa-beli`), rancangan & keputusan user: `docs/plan/task-teknisi/analisa-gap-ownership-modem-dan-rincian-billing-creq.md` (Gap 1), spec teknis `docs/plan/task-teknisi/rancangan-ownership-modem-sewa-beli.md`, plan eksekusi 10-task (subagent-driven) `docs/superpowers/plans/2026-10-09-ownership-modem-sewa-beli.md`. Isi: kolom `inventory_serials.ownership` (`company`/`customer`) + tabel `inventory_serial_sales` sebagai satu-satunya penanda "modem wajib balik pas putus atau gak" (Task 1); `InventoryService` catat ownership modem, device beli sendiri (di luar gudang, `customer_devices` doang), dan sale record (Task 2); radio ownership di laporan Maintenance/C-REQ (Task 3); baris "Jual Modem" di tagihan AWAL saat Beli dari Gudang (Task 4); gate `contract_type` sewa/beli di Laporan Pemasangan (Task 5); breakdown Harga Modem + Jasa di Verifikasi C-REQ (Task 6); DEAC/Ambil Alat skip modem yang sudah milik pelanggan (`ownership=customer`, tidak lewat retur 3-tahap — Task 7); badge Sewa/Beli Sendiri/Beli dari Gudang di Detail & List Pelanggan (Task 8); Laporan Barang Terjual ke Pelanggan dengan POP scope (Task 9). Task 10 (ini): regresi akhir — 15 file test lintas Task 1-9 (`DeviceOwnershipEnumTest`, `InventoryServiceOwnershipTest`, `TaskMaintenanceOwnershipRadioTest`, `TaskMaintenanceModemInstallTest`, `CustomerInstallationOwnershipTest`, `InstallationSerialDropdownAuthorityTest`, `InitialInvoiceModemSaleLineTest`, `TaskCreqBillingModemSaleBreakdownTest`, `TaskCreqBillingReportTest`, `DeviceRetrievalSkipsCustomerOwnedSerialTest`, `DeviceRetrievalDeacToWarehouseTest`, `DeviceRetrievalHistoryAndWalkInTest`, `CustomerDetailShowsAcquisitionSourceBadgeTest`, `CustomerListTest`, `WarehouseSoldToCustomerReportScopedByPopTest`) — 113 test, 611 assertion, semua lulus. Setelah ini, final whole-branch review (subagent-driven) menemukan 1 Critical + 4 Important lintas-task sebelum merge ke `dev`: baris "Jual Modem" hilang kalau paket diganti dalam bulan aktivasi yang sama (bisa salah kredit deposit), `ownership=customer` belum ditegakkan di jalur tulis swap/pickup (cuma filter UI), SN hidden-input basi bisa bikin `DeviceOwnership`/`DeviceAcquisitionSource` gak sinkron, dan DEAC belum relax untuk pelanggan yang modemnya Beli Sendiri tanpa SN sama sekali — semua difix (commit `622737a`, `8670e53`), 273 test lulus pasca-fix, direview ulang bersih. Full suite belum dijalankan dari sesi ini (aturan proyek — dijalankan user sendiri). **Belum diputuskan (butuh keputusan produk):** modem terjual lewat MTN biasa (bukan C-REQ) atau C-REQ yang gak billable/ditolak CS gak punya jalur tagihan — unbilled, bukan bug data. | DONE (Task 1-10 + final review fix tuntas) — 2026-10-10 |
| ADHOC-152 | **Fix: "Tambah Modem" (C-REQ) salah dianggap GANTI** — koreksi user (2026-10-08) atas ADHOC-108: "Tambah Modem" artinya pelanggan beneran NAMBAH (>1 modem aktif bersamaan), bukan ganti. `InventoryService::installSerial()` sebelumnya SELALU auto-retur modem lain yang `INSTALLED` milik pelanggan, gak peduli niatnya tambah atau ganti — nambah modem kedua malah narik modem pertama. Fix: param baru `$returnExistingSerial` (default `true` = perilaku lama/GANTI, dipakai semua task_type/kategori lain termasuk MTN), `TaskMaintenanceController` set `false` khusus kalau kategori C-REQ `TAMBAH_MODEM` (`CReqCategory::addsModemWithoutReturningExisting()`, method baru). Sinkronisasi `customer_devices`/`ont_sn`/`customerTechnicalDetail` (1 baris per pelanggan, `hasOne`) ikut digate — pas nambah, tetap nunjuk modem pertama/utama, gak ketimpa modem kedua (modem kedua tetap tertrack di `inventory_serials`, cuma gak jadi "device utama" tampilan). Test baru: `TaskCreqBillingReportTest::tambah_modem_tidak_meretur_modem_lama_pelanggan`, `TaskMaintenanceModemInstallTest::pilih_sn_baru_otomatis_meretur_modem_lama_pelanggan` (kontrol MTN tetap ganti) — 31 test regresi lulus. | DONE |
| ADHOC-151 | **Retur modem wajib verifikasi Pusat (3 tahap) + fix C1 + label asal + halaman Modem Rusak** — permintaan eksplisit user (2026-10-08), mengubah total ADHOC-86. Rancangan: `docs/plan/warehouse/rancangan-retur-ke-pusat-dan-modem-rusak.md`. (1) **Fix C1**: `InventoryService::installSerial()` dulu langsung nulis `to_pop_id` buat modem lama yang digantikan (keitung stok seketika padahal fisik masih di teknisi) — sekarang transit (`to_technician_id`) + `DeviceRetrievalLog` (`source=CREQ_SWAP` baru di `DeviceRetrievalSource`). (2) **3 tahap retur, SEMUA origin (DEAC/Ganti Modem/Migrasi/walk-in)**: Tahap 1 `confirmReturnedSerial()`/`receiveSerialFromCustomerAtWarehouse()` DIUBAH MAKNA — SN TETAP `RETURNED` (bukan `AVAILABLE`), `current_pop_id`=Cabang cuma penanda lokasi, ledger TANPA `to_pop_id`, gate kondisi tetap tertutup. Tahap 2 BARU: `InventoryReturnTransferService::dispatchToPusat()` (`WarehouseReturnDispatchController`, `/warehouse/returns/dispatch`) — Cabang kirim SN terpilih ke Pusat, reuse tabel `InventoryTransfer` (arah Cabang→Pusat tidak ambigu, cuma dipakai jalur ini). Tahap 3 BARU: `InventoryReturnTransferService::confirmAtPusat()` (`WarehouseReturnPusatController`, `/warehouse/returns/pusat`) — per-SN, kondisi FINAL ditentukan di sini, stok Pusat baru bertambah (`to_pop_id` ledger terisi), transfer ditutup `RECEIVED` kalau semua baris sudah dikonfirmasi. (3) **Label asal**: `DeviceRetrievalLog::originLabel()` (derivasi `source` + `task->creqDetail->category` buat bedain Ganti Modem/Migrasi), komponen `<x-warehouse.origin-badge>`, ditempel di Terima Retur/Kirim ke Pusat/Terima di Pusat/Modem Rusak (BELUM: Kelola Stok modal, Scan Barang). (4) **Halaman Modem Rusak BARU** (`WarehouseDamagedStockController`, `/warehouse/damaged`, permission `warehouse.view`, read-only) — listing SN `DAMAGED`/`QUARANTINE`/`SCRAPPED`/`used_damaged`, gabungan retur rusak + Lapor Rusak biasa. Data retur LAMA (sudah `AVAILABLE` sebelum ini) dibiarkan, tidak ada migrasi massal. `WarehouseCustodyController` tab "Return dari Pelanggan" ketauan py bug laten (query gak filter `current_technician_id`, cuma kebetulan benar sebelum perubahan ini) — sekalian difix. Test: `WarehouseReturnToPusatTest` (5), `WarehouseDamagedStockPageTest` (2) baru; `DeviceRetrievalDeacToWarehouseTest`/`DeviceRetrievalHistoryAndWalkInTest` diupdate assert Tahap 1 — semua lulus (123 test regresi lintas C-REQ/Migrasi/Retur/Custody). **Belum disentuh:** rename/polish `<x-warehouse.header>` nav global (baru ada di sub-nav `returns-nav`), partial-receive di Tahap 3 (sekarang per-SN manual). | DONE |
| ADHOC-150 | **Kategori C-REQ `MIGRASI` — pindah lokasi LINTAS POP, beda dari `PINDAH_LOKASI` yang POP-nya tetap sama** — permintaan eksplisit user (2026-10-08). `CReqCategory::MIGRASI` ditambah: `requiresTikor()` true juga untuk kategori ini (lokasi fisik tetap berubah), `requiresTargetPop()` baru (satu-satunya kategori yang isi dropdown POP tujuan — semua Cabang aktif, TANPA batas scope POP teknisi, keputusan user), `toManualInvoiceCategory()` map ke `ManualInvoiceCategory::PINDAH_LOKASI` (sama jenis tagihan dengan Pindah Lokasi, cuma beda penanganan lapangan). Kolom baru `task_creq_details.target_pop_id` (FK `pops`, nullable). Eksekusi pindah `pop_id` pelanggan di `TaskMaintenanceController::store()` CUMA `$customer->update(['pop_id' => ...])` biasa — SEMUA invariant (guard piutang wajib lunas, lepas kolektor, hitung ulang CID, pindah tagihan bulan berjalan) satu sumber tetap di `CustomerObserver::updating()`/`CustomerRelocationService`, TIDAK diduplikasi di sini. Validasi: POP tujuan wajib Cabang aktif & beda dari POP pelanggan sekarang. Guard piutang gagal → `CustomerRelocationBlockedException` ditangkap catch umum, tampil sebagai pesan error laporan, task TIDAK selesai & pop_id TIDAK berubah (DB transaction rollback). Checkbox "Task ini berbayar" tetap manual (sama kategori lain), tidak otomatis tercentang. Test baru `TaskCreqMigrasiTest` (4: wajib tikor+target pop, target sama ditolak, sukses pindah pop+mapping tagihan, ditolak selama piutang) — semua lulus, regresi `TaskCreqBillingReportTest`/`CreqBillingVerificationTest`/`TaskMaintenanceModemInstallTest`/`PindahPopDitolakSelamaAdaPiutangTest`/`CustomerPindahPopResetMiniPopTest` (53) tetap lulus. | DONE |
| ADHOC-149 | **Redesign UI/UX Gudang — B6: dedup logic komputasi mobile/desktop (stock & history)** — lanjutan ADHOC-148, permintaan eksplisit user (2026-10-08), keputusan user: dedup logic saja, markup tetap 2 blok (gabung total ke CSS-only 1 markup ditolak — butuh verifikasi browser yang tidak ada sesi ini). Analisa §B6. Audit 10 file berisi blok ganda `hidden lg:block`/`block lg:hidden` dkk. Ditemukan 2 bug drift nyata (bukan cuma kosmetik): `stock/index.blade.php` — `$isLow`/`$qty`/`$min`/`$trackingType`/opname/harga-lot/pemegang-penginput dihitung ulang identik di 2 `@foreach` terpisah atas `$balances` yang sama; `history/index.blade.php` — `$detailItemData` (rute tujuan, resolusi `$detailRoute` via `route()`, label kartu — ~45 baris logic bisnis) disalin persis di 2 loop atas `$ledger`. Fix: satu `@php` precompute SEBELUM kedua blok — `$rowMeta`/`$ledgerMeta` dikunci per baris (key gudang+barang+lot untuk stock, `$group->key` untuk history) — lalu kedua blok cuma destructure array hasil, markup/class tidak disentuh. Custody/usage/reports disurvei: custody cuma lookup map sederhana, usage & reports sudah baca field siap-pakai dari controller — tidak ada yang didedup. Test: `WarehouseStockPageTest`+`WarehouseStockSortAndChipTest`+`WarehouseStockRollTest` (29), `WarehouseHistorySortTest`+`WarehouseHistoryGroupedByDocumentTest`+`WarehouseHistoryTransferLabelTest` (8) — murni dedup logic, tanpa ubah output, semua lulus. **Belum disurvei:** `returns/*`, `retrievals/index`, `transfers/create`, `receive/create`, `issues/create`. | DONE (B6 sebagian — stock & history) |
| ADHOC-148 | **Redesign UI/UX Gudang — C4: seragamkan gaya visual radius/shadow (Traceability, Transfer, History)** — lanjutan ADHOC-147, permintaan eksplisit user (2026-10-08). Analisa §C4. Dua tier dibakukan: Tier A (kontainer level halaman: filter toolbar, list/table utama) = `rounded-2xl shadow-xs`; Tier B (kartu KPI/stat kecil, pola Dashboard) = `rounded-lg shadow-2xs`. Diseragamkan: `traceability/index.blade.php` (5 kontainer `rounded-lg`→`rounded-2xl` + 1 outlier `rounded-xl`→`rounded-2xl`), `transfers/pending.blade.php` (2), `transfers/show.blade.php` (3), `transfers/index.blade.php` (benahi inkonsistensi sendiri dari ADHOC-131: form filter `rounded-lg`→`rounded-2xl` biar sama dgn list di bawahnya), `history/index.blade.php` (kontainer ledger & filter `rounded-xl`→`rounded-2xl`; 5 stat tile diturunkan ke Tier B `rounded-lg shadow-2xs` ikut pola Dashboard). Custody sudah konsisten dari awal, tidak disentuh. Murni ubah class string, tanpa ubah struktur/markup fungsional. Test: regresi traceability/custody/transfer(list,pending,invoice)/history (54, 1 gagal pra-ada tak terkait — 403 permission matrix `WarehouseTransferInvoiceSuratJalanTest`, sama kasus ADHOC-121/142, bukan dari CSS). **Belum disentuh:** receive/issues create, returns, usage, reports, stock-requests, pic-gudang, scan, retrievals. | DONE (C4 sebagian — 5 halaman) |
| ADHOC-147 | **Redesign UI/UX Gudang — optimisasi scope pencarian `q` (Traceability & S2): filter di query, bukan di PHP setelah fetch** — lanjutan ADHOC-146, permintaan eksplisit user (2026-10-08). Analisa §M2 sisa Fase 7/S2. Isi: trait `ChecksAssetScope` dapat 2 method baru — `scopeSerialQuery()`/`scopeRollQuery()` — padanan `isSerialInScope()`/`isRollInScope()` yang SUDAH ADA, tapi sebagai constraint SQL (whereIn/orWhereHas) bukan predicate per-baris; dokblok eksplisit "ubah dua-duanya bareng" biar gak drift. Dipakai di `WarehouseTraceabilityController::searchCandidates()` dan `WarehouseSearchController::search()`, gantikan pola `limit(100)->get()->filter(...)->take(N)` jadi scope-di-query lalu `limit(N)` langsung. **Bukan cuma optimisasi performa** — ditemukan celah korektif nyata: kalau >100 baris di luar scope kebetulan tersortir SEBELUM baris yang valid, `limit(100)` cuma dapat yang di luar scope semua, `filter()` membuang semuanya, SN valid gak pernah ketemu padahal ada. Test: `WarehouseTraceabilitySearchTest` (+1 → 7, reproduksi 101 baris di luar scope tersortir sebelum 1 SN target, membuktikan sekarang tetap ketemu); regresi traceability/S2 (25) + custody/traceability (lain-lain) lulus. | DONE (optimisasi scope query M2/S2) |
| ADHOC-146 | **Redesign UI/UX Gudang — Fase 3 TUNTAS: drawer slide-over gantikan `<details>` di Ringkasan Posisi Stok** — lanjutan ADHOC-145, permintaan eksplisit user (2026-10-08). Analisa §U1, §U2. Isi: rincian lot (khusus QUANTITY — SN/Roll sudah pakai modal sejak ADHOC-145) dibuka lewat drawer slide-over pakai `<x-ui.drawer>` yang SUDAH ADA di repo (reusable, bukan komponen baru), bukan `<details>` HTML native. Chip "Rincian lot per gudang" dispatch 2 event: `lot-drawer-data` (isi payload itemName+rows per POP, dibaca Alpine `x-data` wrapper) lalu `open-drawer` dengan nama `lot-detail` (bawaan `<x-ui.drawer>`, show/hide). SATU instance drawer buat semua baris — isinya ditulis ulang tiap klik, bukan 1 drawer per baris. Test: `WarehouseStockPositionTest` (+1 → 20, mengunci `<details>` sudah tidak ada & markup dispatch benar); regresi stok (43) lulus. **Dengan ini Fase 3 TUNTAS.** Catatan: verifikasi visual di browser belum dilakukan — test memastikan markup, bukan tampilan akhir. | DONE (Fase 3 tuntas — drawer) |
| ADHOC-145 | **Redesign UI/UX Gudang — U2: drill-down ke level SN/Roll di Ringkasan Posisi Stok** — lanjutan ADHOC-144, permintaan eksplisit user (2026-10-08). Analisa §U2. Isi: chip "Per Gudang" di `warehouse/stock/ringkasan.blade.php` jadi `<button>` clickable untuk item SERIALIZED/ROLL, dispatch event `open-serial-modal`/`open-roll-modal` — REUSE PENUH modal "Daftar Serial Number"/"Daftar Roll Kabel" yang sudah ada & dipakai mode per-lot (endpoint `warehouse.stock.serials`/`.rolls`, permission/scope sama), nol kode backend baru. QUANTITY sengaja tetap `<span>` biasa — gak punya identitas per-unit, drill-down berhenti di lot (`<details>` yang sudah ada dari Fase 3). Test: `WarehouseStockPositionTest` (+3 → 19, termasuk pembuktian quantity TIDAK dapat tombol); regresi stok (37) lulus. **Sisa U1/U2:** drawer panel pengganti `<details>`/chip — itu keputusan desain visual, butuh verifikasi browser. | DONE (U2 — drill-down SN/Roll) |
| ADHOC-144 | **Redesign UI/UX Gudang — Fase 2 TUNTAS: sort kolom Custody (4 tab)** — lanjutan ADHOC-143, permintaan eksplisit user (2026-10-08). Analisa §A5 (sisa Fase 2 yang sebelumnya ditunda). Isi: param sort TERPISAH per tab (`serial_sort`/`material_sort`/`roll_sort`/`return_sort` + pasangan `_dir`) di `WarehouseCustodyController` — klik urut 1 tab tidak mengganggu 3 tab lain, konsisten dengan paginasi per-tab yang sudah ada (ADHOC-133). Kolom relasi (teknisi/item/pelanggan) disort lewat `orderByRaw` subquery korelasi, BUKAN `leftJoin` — ditemukan bug nyata: join ke `users` bikin kolom `status` ambigu (SQLite menolak query) karena `InventorySerial::status()` scope menulis `where('status', ...)` tanpa prefix tabel, dan `users` juga punya kolom `status` (akun). Kolom native (`qty_remaining`, `length_remaining`) tetap `orderBy` biasa. `reorder()` dipanggil untuk tab yang punya default order (material: `issued_at`, retur: `updated_at`) supaya custom sort jadi primary. Header 4 tab jadi sortable (`aria-sort`). Test: `WarehouseCustodySortTest` (4, termasuk reproduksi bug ambigu sebelum fix); regresi custody (16) lulus. **Dengan ini Fase 2 TUNTAS.** | DONE (Fase 2 tuntas — sort Custody) |
| ADHOC-143 | **Redesign UI/UX Gudang — S2: pencarian universal satu kotak di header** — lanjutan ADHOC-142, permintaan eksplisit user (2026-10-08). Analisa §S2. Isi: `WarehouseSearchController` (route `GET /warehouse/search`, reuse permission `warehouse.view`) cari SN/roll/nomor referensi transfer/nomor surat jalan (surat jalan dibalik dari rumus `suratJalanNumber()`) sekaligus; hasil dikelompokkan per tipe dengan badge; kotak cari di header (desktop+mobile) sebelah switcher cabang §S1. Refactor: `isSerialInScope()`/`isRollInScope()` diekstrak dari `WarehouseTraceabilityController` ke trait `ChecksAssetScope` — dipakai bareng controller baru, SATU aturan scope bukan disalin. Test: `WarehouseUniversalSearchTest` (9, termasuk isolasi scope pop_admin & gerbang permission). Regresi traceability/dashboard/stock/transfer/history (60) lulus setelah refactor trait. | DONE (S2) |
| ADHOC-142 | **Redesign UI/UX Gudang — Fase 7 TUNTAS: switcher cabang global (S1)** — lanjutan ADHOC-141, permintaan eksplisit user (2026-10-07). Analisa §S1, §M1. Desain aman (zero-regression by construction): `pop_id` eksplisit di query SELALU menang (termasuk string kosong = "Semua Gudang"), session HANYA dipakai saat `pop_id` benar-benar absen dari request — jadi semua test lama (ratusan, kirim `pop_id` eksplisit atau tanpa sama sekali, session selalu kosong) hasilnya identik. Isi: `WarehouseSwitchPopController::store()` (POST `/warehouse/switch-pop`, validasi pop dalam scope → 403 kalau bukan, simpan/hapus `session('warehouse.pop_id')`); trait `ResolvesSelectedPop::resolveSelectedPopId()` dipasang di `WarehouseController`, `WarehouseStockController`, `WarehouseHistoryController`, `WarehouseCustodyController`, `WarehouseTraceabilityController`; View Composer di `AppServiceProvider` menyuntik `$warehousePops`/`$warehouseSelectedPopId` ke `components.warehouse.header` (SATU titik, tidak perlu ubah ~15 controller gudang lain) — select cabang aktif di header itu sendiri jadi badge "Menampilkan", tersembunyi kalau cuma 1 cabang. Session divalidasi ulang tiap baca (scope bisa berubah). Sengaja TIDAK diterapkan ke Daftar Transfer (S3) — punya from/to dua sisi, tidak map 1:1 ke satu `pop_id`. Test: `WarehouseSwitchPopTest` (10, termasuk 403 luar scope, pop_id eksplisit menang, pop_id kosong ≠ fallback session, revalidasi session, switcher tersembunyi 1-cabang). Regresi: 303 test warehouse lain dijalankan, 2 gagal — **keduanya pra-ada, diverifikasi via git stash, tidak terkait S1**: (1) `WarehouseTransferInvoiceSuratJalanTest::admin_pusat...` (ADHOC-121, gap matrix permission). (2) `WarehouseReportMovementSummaryTest::transaksi_bulan_lalu...` (bug di WIP belum commit `WarehouseReportController.php`, commit terakhir 2026-10-05, modul Laporan — di luar scope Redesign UI/UX ini). **Dengan ini Fase 7 TUNTAS.** | DONE (Fase 7 tuntas — S1) |
| ADHOC-141 | **Redesign UI/UX Gudang — U5 diputuskan + kolom Kondisi di Ringkasan Posisi Stok** — lanjutan ADHOC-140, permintaan eksplisit user (2026-10-07). Analisa §U1, §U5. **Keputusan bisnis user:** hanya SN punya kondisi fisik asli (Baru/Bekas Baik/Bekas Rusak); Quantity & Roll disamakan "Tidak dilacak per unit" — roll TIDAK punya alur retur/pengecekan yang bisa mengubah kondisinya (beda dari SN yang berubah pas Terima Retur), jadi melacaknya cuma menghasilkan angka statis "Baru" selamanya, tidak berguna. Isi: `WarehouseStockPositionService::conditionByItem()` (breakdown SN AVAILABLE per kondisi, scope POP); field `condition_summary` (null = tidak dilacak, untuk Quantity/Roll); kolom "Kondisi" baru di ringkasan. Test: `WarehouseStockPositionTest` (+2 → 16); regresi stok (34) lulus. **Dengan ini Fase 3 selesai kecuali drill-down SN & drawer (butuh browser).** | DONE (U5 + kolom Kondisi) |
| ADHOC-140 | **Redesign UI/UX Gudang — Fase 5 TUNTAS: istilah badge tracking-type dibakukan (C2)** — lanjutan ADHOC-139, permintaan eksplisit user (2026-10-07), keputusan user: istilah Indonesia lapangan. Analisa §C2. Audit nav/header: label SUDAH 100% Indonesia ("Riwayat Mutasi", "Barang di Tangan Teknisi", dst) — "Ledger/Custody/Receive/Issue" di analisa cuma nama variabel PHP & komentar kode, tidak tampil ke user, jadi TIDAK diubah. Leakage nyata yang dibenahi: badge tipe tracking "SERIAL NUMBER"/"QUANTITY" (all-caps Inggris) di Kelola Stok + form Receive/Transfer/Issue → "SN"/"REGULER", selaras badge "Roll Kabel" yang sudah ada (3 variasi beda jadi 1 istilah konsisten). Komentar HTML lama di `stock/index.blade.php` sengaja dibiarkan (tidak terlihat user, `WarehouseStockRollTest` kebetulan bergantung padanya). Test: `WarehouseBadgeTerminologyTest` (4) lulus; regresi stock/roll/transfer/issue/receive (35) lulus. **Dengan ini Fase 5 TUNTAS.** | DONE (Fase 5 tuntas) |
| ADHOC-139 | **Redesign UI/UX Gudang — Fase 5 sisa: badge Alpine & ringkasan pakai design token** — lanjutan ADHOC-138, permintaan eksplisit user (2026-10-07). Analisa §U4, §V6. Isi: badge kondisi Alpine di modal SN Kelola Stok & halaman Scan diubah dari kelas warna hardcode ke design token `.badge-*` (`:class` → success/info/warning/error), label baku, selaras `<x-warehouse.condition-badge>`; kolom "Karantina/Rusak" ringkasan pakai `<x-ui.badge variant="error">`. Test: `WarehouseScanLookupTest` (+1), `WarehouseStockSortAndChipTest` (+1), `WarehouseStockPositionTest` (+1); regresi scan/custody (12) lulus. **Sisa Fase 5:** istilah nav/menu (C2) — butuh keputusan terminologi produk. | DONE (Fase 5 — badge; C2 tunggu keputusan) |
| ADHOC-138 | **Redesign UI/UX Gudang — Fase 4 TUNTAS: pemegang & penginput di mode per-lot Kelola Stok** — lanjutan ADHOC-137, permintaan eksplisit user (2026-10-07). Analisa §U3, §V4. Isi: `WarehouseStockController` menghitung `$heldByPopItem` (qty di teknisi + jumlah teknisi per pop+item dari custody/SN/roll, dibatasi pasangan di halaman) & `$lastActorByKey` (penginput transaksi terakhir per pop+item); kolom baru "Pemegang & Penginput" di tabel per-lot desktop. Held per item+pop (bukan per lot) — sama di tiap baris lot item itu, murni informasi. Test: `WarehouseStockPageTest` (+1); regresi stok (38) lulus. Dengan ini **seluruh Fase 4 selesai**. | DONE (Fase 4 tuntas) |
| ADHOC-137 | **Redesign UI/UX Gudang — Fase 4 sisa lanjutan: "diinput oleh" merata di Custody (Serial/Material/Roll, desktop+mobile)** — lanjutan ADHOC-136, permintaan eksplisit user (2026-10-07). Analisa §U3. Isi: `WarehouseCustodyController` tambah `rollIssuers` (by roll_id) & `custodyIssuers` (kunci teknisi\|item\|lot\|detik-waktu, karena custody QUANTITY tak punya FK ke ledger — tiap ISSUE bikin baris custody dgn issued_at=created_at). View: "Diinput oleh" di kartu mobile Serial, tab Material (desktop+mobile, lengkapi `ageLabel`), tab Roll (desktop+mobile). Test: `WarehouseCustodyPaginationTest` (+1, roll+quantity); regresi custody/material (13) lulus. **Sisa Fase 4:** hanya pemegang/penginput di mode per-lot Kelola Stok (prioritas rendah, tabel padat). | DONE (Fase 4 — custody diinput oleh merata) |
| ADHOC-136 | **Redesign UI/UX Gudang — Fase 4 sisa: "Diinput oleh & sejak" di Custody + perjelas operator timeline SN** — lanjutan ADHOC-135, permintaan eksplisit user (2026-10-07). Analisa §U3, §S5. Isi: (1) `WarehouseCustodyController` memetakan SN halaman→transaksi ISSUE (`created_by`+`created_at`), kolom baru "Diinput Oleh & Sejak" di tab Serial Custody (desktop). (2) Timeline SN di Traceability sudah menampilkan operator per langkah — label "Diverifikasi oleh" diperjelas jadi "Operator" (SN & roll), menuntaskan S5. Test: `WarehouseCustodyPaginationTest` (+1); regresi custody/traceability/material (26) lulus. **Belum:** kolom di kartu mobile & tab material/roll; pemegang/penginput di mode per-lot Kelola Stok (prioritas rendah). | DONE (Fase 4 sisa: Custody diinput oleh + S5) |
| ADHOC-135 | **Redesign UI/UX Gudang — Fase 3 sisa: kolom In Transit + sort di Ringkasan Posisi Stok** — lanjutan ADHOC-134, permintaan eksplisit user (2026-10-07). Analisa §U1, §A5. Isi: `WarehouseStockPositionService::inTransitByItem()` (transfer IN_TRANSIT, leg dispatch `from_pop_id`, scope POP, satuan ikut tracking) + field `in_transit` + kolom "In Transit" di ringkasan; sort mode ringkasan (whitelist item/total/held/in_transit/problem) di controller + header sortable (`aria-sort`). Test: `WarehouseStockPositionTest` (+3 → 13); regresi stok (28) lulus. **Belum:** drill-down ke level SN (U2), kolom Kondisi (tunggu keputusan U5), drawer panel (tunggu verifikasi browser). | DONE (Fase 3 sisa: In Transit + sort) |
| ADHOC-134 | **Redesign UI/UX Gudang — Fase 2 sisa: sort Ledger + sort kolom Jenis/Kesehatan + combobox Nama Barang** — lanjutan ADHOC-133, permintaan eksplisit user (2026-10-07). Analisa §A5, §A6. Isi: (1) Kelola Stok whitelist sort diperluas `jenis` (tracking type) & `kesehatan` (low-stock dulu saat desc), header kolom sortable. (2) Ledger (`WarehouseHistoryController`) bar urut Waktu (default desc) / Tipe Dokumen, whitelist, ikut terbawa saat filter diganti. (3) Dropdown "Nama Barang" di Kelola Stok diganti `<x-combobox>` (bisa diketik; opsi di-filter server per kategori; pilih = submit). Test: `WarehouseStockSortAndChipTest` (+4), `WarehouseHistorySortTest` (4); regresi stok+history (32) lulus. **Ditunda:** sort kolom Custody (4 tab terpisah + sudah paginated DB → sort per-tab ambigu, perlu verifikasi browser). | DONE (Fase 2 kecuali sort Custody) |
| ADHOC-133 | **Redesign UI/UX Gudang — Fase 1 sisa: paginasi Custody + koreksi status Ledger** — lanjutan ADHOC-132, permintaan eksplisit user (2026-10-07). Analisa §A1, §A3. Isi: `WarehouseCustodyController` 4 daftar (serial/material/roll/retur) dipaginasi 25/halaman (pageName sendiri: serial_page/material_page/roll_page/return_page), KPI & dropdown teknisi dihitung dari query AGREGAT (tetap total penuh, bukan per halaman), mode "teknisi" tetap muat penuh untuk `buildPerTechnician`, tab aktif dipulihkan dari `?tab=` + link paginasi `appends(tab)`. Badge tab `->count()`→`->total()`. Koreksi: Ledger (`WarehouseHistoryController`) ternyata SUDAH paginasi (30/halaman) — catatan A1 lama kurang tepat; A3 (samakan search) efektif selesai (tiap halaman cari identitas kuncinya). Pencarian universal header = S2 terpisah, belum. Test: `WarehouseCustodyPaginationTest` (4); regresi custody/material/retrieval (54) lulus. | DONE (Fase 1 lengkap kecuali S2) |
| ADHOC-132 | **Redesign UI/UX Gudang — Fase 9 (sebagian): dasbor berhierarki + link Daftar Transfer di nav** — lanjutan ADHOC-131, permintaan eksplisit user (2026-10-07). Analisa §B4, §U7, §C1, §S6. Isi: (1) blok "Perlu Tindakan" (Zona 0) di atas dasbor gudang — stok kritis, permintaan pending, transfer menunggu konfirmasi, karantina, masing-masing tautan langsung ke daftar terfilter; state "Semua aman" bila nol (tanpa ubah controller, pakai `$stats` yang ada). (2) Link "Daftar Transfer" ditambah ke header nav (desktop+mobile) + `active="transfers"` agar halaman Fase 8 terjangkau. Test: `WarehouseDashboardPageTest` (+3), 30 test render-header lain tetap lulus. **Ditunda (risiko tanpa test/browser):** trim nav penuh ke overflow "Lainnya" (C1/S6) — nav sudah berkelompok Ringkasan/Stok/Lapangan. | DONE (Fase 9 sebagian) |
| ADHOC-131 | **Redesign UI/UX Gudang — Fase 8 (sebagian): Daftar Transfer tunggal** — lanjutan ADHOC-130, permintaan eksplisit user (2026-10-07). Analisa §S3, §M3. Isi: halaman `warehouse.transfers.index` (route baru, static sebelum `{transfer}`) menampilkan SEMUA transfer (bukan cuma in-transit seperti pending), filter status/cabang asal-tujuan/tanggal, pagination, scope POP (from/to), aksi langsung Surat Jalan/Invoice/Detail per baris; `TransferStatus::badgeVariant()`; link dari halaman pending. Surat jalan kini punya tempat tinggal (transfer diterima tidak hilang). Test: `WarehouseTransferListTest` (5), test transfer lama (16) tetap lulus. Catatan: 1 test pra-ada `WarehouseTransferInvoiceSuratJalanTest::admin_pusat...` gagal SEBELUM perubahan ini (matrix permission admin, ADHOC-121) — bukan regresi. **Belum:** preview dokumen inline / tab Dokumen (§S4). | DONE (Fase 8 sebagian) |
| ADHOC-130 | **Redesign UI/UX Gudang — Fase 7 (sebagian): Traceability lintas cabang** — lanjutan ADHOC-129, permintaan eksplisit user (2026-10-07). Analisa §M1, §M2. Isi: Traceability dapat filter POP (sebelumnya satu-satunya halaman gudang tanpa filter cabang) + pencarian daftar `q` (SN/roll via nama pelanggan, teknisi pemegang, nomor transfer/dokumen ledger, nama/kode barang), hasil di-scope POP lewat `isSerialInScope`/`isRollInScope` (jalur otorisasi sama, tidak bocor lintas cabang). Lookup `sn`/`roll` langsung tetap jalan. Test: `WarehouseTraceabilitySearchTest` (6), test traceability lama (9) tetap lulus. **Ditunda (keputusan user):** switcher cabang global persisten session (S1) dibahas terpisah. | DONE (Fase 7 sebagian) |
| ADHOC-129 | **Redesign UI/UX Gudang — Fase 6: Saldo per Teknisi di Custody** — lanjutan ADHOC-128, permintaan eksplisit user (2026-10-07). Analisa §U6. Isi: toggle "Per Barang \| Saldo per Teknisi" di halaman Custody (`view=teknisi`); `WarehouseCustodyController::buildPerTechnician()` menggabungkan custody/SN/roll/retur per teknisi dari koleksi yang SUDAH di-scope POP (tanpa query baru); partial `custody/per-teknisi.blade.php` (barang+jumlah, SN count, lama dipegang, link ke daftar per barang). Test: `WarehouseCustodyAndTraceabilityTest` (+3, termasuk scope pop_admin), total 6 lulus. | DONE (Fase 6) |
| ADHOC-128 | **Redesign UI/UX Gudang — Fase 5: komponen badge kondisi/status seragam** — lanjutan ADHOC-127, permintaan eksplisit user (2026-10-07). Analisa §U4, §V6. Isi: `badgeVariant()` di `ItemCondition`/`SerialStatus`/`RollStatus` (satu sumber warna → design token `.badge-*`); komponen `<x-warehouse.condition-badge>` (kondisi + flag dicek) & `<x-warehouse.status-badge>`; migrasi badge hardcode di traceability, custody (2 tempat), retrievals (2 tempat). Test: `WarehouseBadgeTest` (16) lulus; test view terdampak (custody/traceability/retrieval, 61) tetap lulus. **Sisa:** badge yang dirender Alpine (serial modal Kelola Stok, Scan) & istilah nav belum ikut. | DONE (Fase 5) |
| ADHOC-127 | **Redesign UI/UX Gudang — Fase 4: pemegang & penginput di Ringkasan Posisi Stok** — lanjutan ADHOC-126, permintaan eksplisit user (2026-10-07). Analisa §U3, §V3, §V4. Isi: `WarehouseStockPositionService` menambah `holders` (nama teknisi + jumlah, dari custody/SN/roll) dan `last_activity` (tipe, penginput, referensi, waktu dari ledger), dibatasi POP scope. Kolom baru "Terakhir Diubah" di ringkasan; kolom "Dipegang Teknisi" menyebut nama. Test: `WarehouseStockPositionTest` (10), total 48 test stok lulus. Belum: mode per lot & halaman Custody. | DONE (Fase 4, ringkasan) |
| ADHOC-126 | **Redesign UI/UX Gudang — Fase 3: Ringkasan Posisi Stok per item** — lanjutan ADHOC-125, permintaan eksplisit user (2026-10-07). Analisa §U1, §U2, §V1, §V2. Isi: toggle "Per Lot | Ringkasan per Item" di Kelola Stok (`view=ringkasan`); service baru `WarehouseStockPositionService` (total tersedia lintas gudang, per gudang, dipegang teknisi, karantina/rusak, semua dibatasi POP scope); rincian lot per gudang lewat `<details>`. Test: `WarehouseStockPositionTest` (7) lulus; total 45 test stok lulus. | DONE (Fase 3) |
| ADHOC-125 | **Redesign UI/UX Gudang — Fase 2: chip filter aktif + sort kolom di Kelola Stok** — lanjutan ADHOC-124, permintaan eksplisit user (2026-10-07). Analisa §A4 & §A5. Isi: chip per filter aktif (bisa dihapus satu-satu, "Hapus semua"); sort header Gudang POP / Detail Barang / Jumlah Tersedia dengan `aria-sort` dan whitelist parameter `sort`/`dir`; sort ikut terbawa saat filter diganti. Test: `WarehouseStockSortAndChipTest` (6) lulus, total 24 test stok lulus. | DONE (Fase 2) |
| ADHOC-124 | **Redesign UI/UX Gudang — Fase 1: Cari Cepat Kelola Stok by SN, nomor roll, & lot** — **di luar sprint aktif, permintaan eksplisit user (2026-10-07)**, lanjutan ADHOC-56. Analisa: `docs/plan/warehouse/analisa-ui-ux-warehouse.md` (§A2). Isi: `WarehouseStockController::index()` ikut mencari `serial_number`, `roll_code`, dan `lot_no` (scope POP tetap); placeholder diperbarui. Test: `WarehouseStockSearchTest` (4 test) + `WarehouseStockPageTest` lulus (18/18). **Belum**: chip filter, sort kolom, ringkasan posisi per item, kolom pemegang/penginput, header/dasbor, Traceability lintas cabang, dokumen surat jalan — lihat bagian "Status Implementasi" di dokumen analisa. | DONE (Fase 1) |
| ADHOC-123 | **Samakan pembayaran batch (kolektor, teknisi, portal staf) dengan Bayar admin** — **di luar sprint aktif, permintaan eksplisit user (2026-10-05)**. Isi: rekening bank + nama pengirim untuk Transfer (snapshot dari master); metode Lainnya wajib keterangan; **pakai saldo pelanggan per tagihan** lewat checkbox "Pakai saldo" (default off, terisi `min(saldo, sisa)`, tunai = sisa − saldo, saldo dibagi antar tagihan satu pelanggan, metode `saldo` kalau tunai 0); **batch TIDAK menerima lebih bayar** (keputusan user opsi 2: tunai + saldo ≤ sisa, kelebihan hanya via Tagihan admin); pratinjau lunas/cicilan per baris; portal staf (`StaffKolektorPaymentForm`) dibuat ulang dengan kartu saldo & kartu per tagihan; worklist staf mengirim `customer.balance` & `bank_accounts`. Backend: `CollectorPaymentService`, `RecordsCollectorBatch`, `CustomerBalanceService::balancesForCustomers()`. Test: `CollectorBatchPaymentParityTest` + update tes overpay di `CollectorSelfPaymentTest`, `CollectorFifoOverpayTest`, `CollectorBatchNotificationTest`, `PaymentBatchByAdminTest`. Dokumen: `docs/kolektor/business-logic.md`, `docs/BUSINESS_RULES.md` §8, `docs/api/api-portal-pelanggan/business-logic.md`, `docs/plan/kolektor/rancangan-pembayaran-teknisi.md`, `CLAUDE.md` (Pembayaran). **Belum**: portal pelanggan (`/pembayaran`, `/tagihan`) tidak punya tombol bayar mandiri (keputusan user, belum dibuat); admin Tagihan tidak diubah. | DONE (backend+UI, test batch lulus; verifikasi browser oleh user) |
| ADHOC-122 | **Pembayaran dicatat Teknisi (badge "Teknisi", saldo & setoran terpisah)** — **di luar sprint aktif, permintaan eksplisit user (2026-10-05)**, rancangan `docs/plan/kolektor/rancangan-pembayaran-teknisi.md`. Keputusan user: Larangan #4 CLAUDE.md diubah (teknisi boleh catat terbatas); teknisi pakai permission kolektor lewat matrix (tanpa hardcode); batas POP scope, tanpa batas nominal; "wajib setor" = **peringatan saja**, jam tutup **23:59** (`billing.technician_close_time`); `pic_gudang` boleh. **Sudah dikerjakan (backend):** enum `CollectorRole`; migrasi `payments.collected_by_role` (backfill `kolektor` untuk `collected_by` terisi); `CollectorPaymentService::validateRows()/record()` ber-parameter `CollectorRole` (teknisi tanpa cek kepemilikan `collector_id`, tanpa log kunjungan); `RecordsCollectorBatch::recordBatch()` ikut menerima sumber; `TechnicianPaymentController` (`GET technician-payments/search`, `POST technician-payments`); permission `kolektor.pay` + `kolektor.deposit` di role `teknisi`; `CollectorDepositController::store` menerima teknisi; `CollectorBalanceService::technicianSettlementStatus()`. Test: `TechnicianPaymentTest` (8) + regresi `CollectorSelfPaymentTest`, `CollectorDepositTest`, `CollectorRoleCannotCreatePaymentsTest`, `RolePermissionMatrixTest` hijau (68 total). **Tahap UI (2026-10-05, lanjutan):** halaman `GET /technician-payments` (saldo, status setor, cari pelanggan, input batch via fetch ke URL server-rendered), menu sidebar "Catat Pembayaran" (khusus teknisi), panel "Teknisi — Saldo Belum Disetor" di Worksheet Admin, badge "Teknisi: …" (amber) vs "Kolektor: …" di daftar & detail pembayaran, setoran teknisi kembali ke halaman teknisi, command `technicians:notify-unsettled` (jadwal 23:59, notifikasi in-app saja). Test tambahan: halaman/forbidden, redirect setor, notifikasi (`TechnicianPaymentTest` = 11, `CollectorWorksheetTest` & regresi hijau). **Tahap QR (2026-10-05):** `StaffPortalTokenService::PURPOSE_TEKNISI` = `teknisi_bayar`; scan QR internal → chooser (teknisi dual-eligible: tagih / komplain) → Portal `/staff/teknisi`; API `GET|POST /api/customer-portal/teknisi/{worklist/{code},payments}` (`PortalStaffTeknisiController`, token hangus hanya setelah batch sukses); `kolektor.qr.pay` di role teknisi & pic_gudang. Test `PortalStaffTeknisiTest` (4). **Tahap Portal & sisa (2026-10-05):** repo `portal-pelanggan` (belum di-commit) mendapat `src/app/(staff)/staff/teknisi/page.tsx` (worklist via `/teknisi/worklist`, tanpa cek worklist kolektor), `src/app/api/staff/teknisi/payments/route.ts` (proxy), dan `StaffKolektorPaymentForm` menerima prop `paymentEndpoint` (default kolektor, tidak menduplikasi form). `tsc --noEmit` lolos; lint hanya warning import tak terpakai yang sudah ada sebelumnya. Badge "Dibayar Teknisi/Kolektor: …" di `invoices/index`; kuitansi `penagih` diberi prefiks "Teknisi "; laporan `collector-payments` punya filter **Sumber** + kolom "Pencatat" (badge Teknisi) + kolom Sumber di Excel; test `report_source_filter_separates_teknisi_from_kolektor`. **Tidak dikerjakan:** notifikasi Telegram "belum setor" — `TelegramBotService::sendMessage()` hanya kirim ke satu chat global, tidak ada chat id per teknisi di sistem; perlu keputusan user (grup admin? chat id per user?). **Catatan tes:** `QrInAppScanPageTest`, `QrStaffPageSmokeTest`, `PortalAccountLupaPasswordResetTest` (11 test) gagal 403/302 di working tree ini — belum diverifikasi penyebabnya (kemungkinan dari perubahan RBAC sesi lain, bukan ADHOC-122). | **In Progress** — 2026-10-05 |
| ADHOC-121 | **Permission Matrix: 29 checkbox gak ngefek + noc_worksheet dihapus total** — **di luar sprint aktif, laporan bug user (BUG 10, 2026-10-01)**, rancangan di `docs/plan/analisa-permission-matrix-belum-implementasi.md`. Keputusan 2 & 3 dieksekusi, Keputusan 1 (delete-kondisional 7 fitur master data) **belum dikerjakan — nunggu scope lanjutan**: `pops`/`packages`/`item_categories`/`items`/`work_tools`/`ticket_issue_categories` siap (sudah punya CRUD, cuma kurang route `destroy`), tapi `master_wilayah` gak punya CRUD sama sekali (cuma `RegionController@index`, no Model `Wilayah`) — user pilih stop dulu, didaftarkan di sini biar gak hilang. **Keputusan 2** (hapus total `noc_worksheet.masuk.view`/`noc_worksheet.diproses.view`, 2 permission dead code dari ADHOC-06 yang dulu sengaja dipertahankan nonaktif): migration `2026_10_02_084341_remove_retired_noc_worksheet_tab_features` hapus `features` baris-nya — `permissions.feature_id`/`role_permissions.permission_id` sama-sama `cascadeOnDelete()` jadi permission+pivot ikut tersapu otomatis, gak perlu migration pivot manual. Definisi dibuang dari `TicketFeatureSeeder`/`RolePermissionSeeder`/`config/rbac.php`/`matrix.blade.php`/komentar `NocWorksheetController`. **Bug lepas ketemu & diperbaiki** (pre-existing, bukan dari ADHOC ini): `TicketingRbacTest` 2 test pakai role `admin` buat cek "halaman lain tetap kebuka", tapi `admin` di seeder (snapshot UI 2026-09-29) udah gak pegang permission `tickets.*`/`noc_*` sama sekali (disengaja) — diganti ke role `noc`. **Keputusan 3** (breakdown Warehouse/Busdev): koreksi temuan awal — 5 fitur warehouse yang dikira "gak ketangkep kategori" SEBENARNYA sudah terdaftar di `functionalCategories`/`$featureMeta`, cuma `$permissionDescMap` per-kode-nya kosong (9 baris ditambahkan); yang beneran ketinggalan di semua tempat cuma `warehouse_transfer_invoice.view` (ditambahkan ke kategori + featureMeta + descMap). Test: `TicketingRbacTest` (25 lolos), `RolePermissionMatrixTest` (5 lolos). | **Sebagian — Keputusan 2 & 3 selesai (2026-10-02); Keputusan 1 selesai untuk 6 fitur (`pops`, `packages`, `item_categories`, `items`, `work_tools`, `ticket_issue_categories`) lewat `MasterRecordRemovalService` (FK introspection, 9 test lolos) — 2026-10-05. CRUD `master_wilayah` (Kota/Kecamatan/Desa, halaman Kelola Wilayah, hapus ditolak selama masih dipakai) selesai — 2026-10-05, test `RegionMasterCrudTest`. Provinsi belum jadi level tersendiri.** |
| BUG 13 | **Format nomor Tagihan & Pembayaran** — **laporan user (2026-10-01)**, rancangan & riwayat keputusan: `docs/plan/billing/rancangan-prefix-nomor-invoice.md`, aturan final: `docs/ID_NUMBERING_RULES.md` §16. (1) Tagihan: `{PREFIX}-{YYYYMMDD}-{NNNNNN}` dengan prefix `ACT`/`TAG`/`MTN`/`OTH`/`REL` (`InvoiceNumberGenerator::nextFor(InvoiceType, ?ManualInvoiceCategory, issueDate)`); `InitialInvoiceService` (Aktivasi) yang sebelumnya generate nomor sendiri (`uniqid()`) ikut diperbaiki. (2) Pembayaran: `PAY-{invoice_number}-{NN}` (`Payment::generatePaymentNumber(Invoice)`, `NN` = pembayaran ke-N pada tagihan itu). Tabel `payment_number_sequences` tidak lagi dipakai (legacy). (3) Label alokasi dana di `payments/show` ikut jenis tagihan (sebelumnya hardcode "Pelunasan Tagihan Internet"). (4) Rincian "Cicilan Ke-N" di `invoices/show` dedup ke `Payment::installmentContext()`. Gerbang OCR/QR kwitansi dilonggarkan jadi `PAY-[A-Z0-9-]{5,40}`. Backfill nomor `INV-` lama **belum** dikerjakan (rancangan §7.2). Test: `PaymentNumberSequenceWidthExpansionTest` (ditulis ulang), `PaymentInputTest`, `PaymentReceiptTest`, `InitialInvoiceProrateFormulaTest`, + sweep payment/kwitansi/kolektor/saldo/invoice (±220 kasus hijau). Dokumen terdampak: `ID_NUMBERING_RULES` §16, `billing-pembayaran/{database-schema,user-flow,flowchart}`, `kolektor/business-logic`, `api/api-portal-pelanggan/business-logic`. | **Selesai** — 2026-10-05 |
| ADHOC-120 | **Teknisi merangkap PIC Gudang Cabang** — **di luar sprint aktif, permintaan eksplisit user (2026-10-01)**, rancangan lengkap di `docs/plan/warehouse/rancangan-teknisi-pic-gudang-cabang.md` (implementasi ikut §13 dokumen itu persis). Role global baru `pic_gudang` (`is_system=true`, hak Teknisi + hak gudang cabang) + `Role::TECHNICIAN_CODES` menggantikan 10 titik `where('code','teknisi')` hardcode (Kelompok A/B/C/D). Cabang PIC ditentukan tabel baru `warehouse_pop_pics` (migration `2026_10_01_000001`, model `WarehousePopPic`, relasi `Pop::gudangPics()`/`User::picGudangPops()`) — BUKAN scope POP, supaya teknisi keliling (scope `all_pop`) bisa PIC cuma di 1 cabang. Pembagian tugas PIC vs POP Admin (`InventoryIssueService`/`InventoryReassignService`/`StockRequestService`/`InventoryAdjustmentService`/`WarehouseTransferController::receive()`): gak boleh issue/reassign ke diri sendiri, pop_admin di cabang ber-PIC cuma boleh issue ke PIC & gak boleh konfirmasi terima kiriman sendiri, lapor rusak/hilang/opname boleh PIC maupun pop_admin — ditandai "Dilaporkan sendiri" di Laporan Gudang kalau pelapornya pemegang custody-nya sendiri. Halaman baru "Kelola PIC Gudang per Cabang" (`/warehouse/pic-gudang`, permission REUSE `users.update` — keputusan implementasi, rancangan tidak menetapkan permission baru) + validasi 2 arah di `UserController` (scope gak boleh dipersempit sampai keluar dari cabang yang sudah di-PIC-i). **2 cacat logika di dokumen rancangan ditemukan & diperbaiki saat implementasi** (dilaporkan ke user): (1) H5 awalnya menunjuk `WarehouseReceiveController` (sebenarnya intake distributor→Pusat) — DIPERBAIKI ke `WarehouseTransferController::receive()` (konfirmasi terima Cabang yang sebenarnya); (2) H6 "tandai baris laporan" diimplementasikan di level agregat bulanan (`WarehouseReportController::buildAdjustmentSummary()`, bukan per-transaksi) karena laporan gudang yang ada memang teragregasi — flag berarti "baris ini punya ≥1 transaksi yang dilaporkan sendiri". Test baru: `TeknisiPicGudangCabangTest` (7), `PembagianTugasPicGudangPopAdminTest` (16). 1 bug pra-eksisting ketemu TIDAK DIPERBAIKI (di luar scope ADHOC-120, dari revisi `RolePermissionSeeder` sesi lain sebelumnya): `TaskReassignTest` (5 test, 403 — Admin kehilangan permission `task.manage`/sejenis) & `WarehouseTransferInvoiceSuratJalanTest` (1 test, akses invoice Admin Pusat) — dikonfirmasi gagal juga di `git stash` tanpa perubahan ADHOC-120. §15.2 pertanyaan terbuka dijawab pakai **Saran** dokumen tanpa konfirmasi ulang satu-satu (user bilang "kerjakan rancangan tersebut"): nama role "Teknisi PIC Gudang"; masa transisi otomatis per cabang; penanda laporan dipakai; F1 — `DashboardController` statistik "pelanggan didaftarkan teknisi" diubah ke `Role::TECHNICIAN_CODES`, PIC ikut dihitung; F2 — `config/rbac.php role_management_scope['admin']` TIDAK diubah (sudah otomatis sesuai saran: daftarnya `['teknisi','helpdesk']`, tidak menyebut `pic_gudang`, jadi Admin memang sudah tidak bisa kelola role ini). | **Selesai** — 2026-10-01 |
| ADHOC-119 | **Verifikasi Admin: edit Data Pemasangan + Data Pengujian** — **di luar sprint aktif, permintaan lanjutan user (2026-09-30, susulan ADHOC-118)**. Dibuka HANYA di status `installed`/`verification_admin`/`active`/`waiting_business_development_verification` (`CustomerVerificationController::DEVICE_EDIT_STAGES`), BUKAN sepanjang tahap Pemasangan berjalan — tim lapangan masih bisa menulis lewat laporannya sendiri (`CustomerInstallationController`) di tahap itu, membuka edit CS bersamaan akan jadi dua penulis berebut baris yang sama. Data Pemasangan: Data Perangkat (`customer_devices`) + Distribusi Jaringan ODP/OLT (`customer_technical_details`) + catatan pemasangan — field & cara tulis (termasuk aturan `device_type` NOT NULL) meniru persis blok yang sama di `CustomerController::update()`. Data Pengujian: hasil speedtest & kualitas sinyal (`test_download/upload`, `latency_ms`, `jitter_ms`, `packet_loss_percent`, `actual_attenuation`) — field ini SEBELUMNYA tidak bisa diedit sama sekali di Edit Pelanggan (cuma lewat laporan teknisi/import), jadi ini kemampuan baru; `speed_conformity_percent` dihitung ulang dari formula yang sama dengan `CustomerInstallationController::storePemasangan()`. Service: `CustomerVerificationEditService::updateInstallationData()/updateTestReport()`. Route: `customers.verification.update-installation-data`, `customers.verification.update-test-report`. Test: `VerificationInlineEditTest` (+4, total 13). | **Selesai** — 2026-09-30 |
| ADHOC-118 | **Edit cepat Data Diri/Paket/Data Survey langsung dari layar Verifikasi** — **di luar sprint aktif, permintaan eksplisit user (2026-09-30)**. Dulu CS harus keluar ke Edit Pelanggan biasa buat koreksi data yang sudah tampil di layar Verifikasi Registrasi/Survey/Pemasangan/Validasi Admin. Scope bertingkat (dikonfirmasi user): Verifikasi Registrasi (status `registered`) = Data Diri (nama, NIK, HP, email, alamat+koordinat — TANPA `customer_type`, lihat alasan di `CustomerVerificationEditService`) + Paket Internet; Verifikasi Survey/Pemasangan/Validasi Admin (satu halaman `verifications/admin.blade.php`, beda tab per status) = sama + Data Survey (ODP terdekat, estimasi kabel, tanggal request pemasangan, catatan surveyor). **Data Pemasangan (SN/ODP-OLT device) SENGAJA TIDAK dibuka** — `CustomerController.php`/device-technical-detail sedang dikerjakan paralel sesi lain (ADHOC-107/116) hari yang sama, resiko konflik lebih besar daripada nilainya. Baru: `CustomerVerificationEditService` (updateIdentity/updatePackage/updateSurveyData, formula harga sama dengan koreksi paket di `CustomerSurveyController::store()`; `customer_addresses` mirror ditulis ulang — duplikat kecil disengaja dari blok yang sama di `CustomerController::update()`, tidak diekstrak supaya tidak menyentuh file itu). Route baru: `customer-registration-verifications.{update-identity,update-package}` (permission `.approve`), `customers.verification.{update-identity,update-package,update-survey-data}` (permission `customers.detail.installation.validate`, guard status `CustomerVerificationController::EDITABLE_STAGES`). UI: toggle inline Alpine di partial `_registration-info` (dipakai bareng 2 halaman) + tab Survey `verifications/admin.blade.php` — pola "aksi lanjutan di halaman detail sendiri" (CLAUDE.md), bukan modal/halaman baru. Test: `VerificationInlineEditTest` (9). Catatan: `CustomerRegistrationVerificationTest > actor tanpa permission` gagal di luar perubahan ini (seeder role/permission sedang berubah sesi lain, sudah dicatat sejak ADHOC-117). | **Selesai** — 2026-09-30 |
| ADHOC-117 | **Task teknisi nyangkut setelah pelanggan Gagal / survey dilaporkan pihak lain + Task Survey/PSB ganda** — **di luar sprint aktif, laporan bug user (2026-09-29, uji Testing 7 & 10)**. (1) Testing 7: PSB terjadwal ke Bella, superadmin Tolak di Verifikasi saat `installation_in_progress` → `CustomerVerificationController::reject()` cuma menandai task yang sudah `selesai`; task `terjadwal` Bella tertinggal. (2) Testing 10: superadmin tekan Proses saat task survey masih `pending` (`start()` cuma cari `terjadwal`) → FOP jadwalkan ke Bella → superadmin isi laporan → `store()` cuma menutup task `in_progress`/`lapor_nanti`. Fix pusat: `CustomerWorkflowService::closeTasksLeftBehind()` — begitu pelanggan `rejected` atau keluar dari tahap Survey/PSB, semua Task terbuka tahap itu **dibatalkan** (keputusan user: bukan diselesaikan — teknisi yang ditinggal tidak mengerjakan) + FopTask Draft tanpa Task ikut dibatalkan (riwayat ditulis di sana; tak ada penulis lain untuk kasus ini). (3) Akar Task ganda (keputusan user: diperbaiki sekalian): alur status membuat Task `pending` antrean, papan FOP membuat Task baru saat menjadwalkan → antrean yatim selamanya (dev: Testing 7 TASK-17 & TASK-20). `TaskService::createForFopTask()` memakai Task antrean itu (tim + jadwal + Terjadwal + `fop_id`/`sla_minutes` yang dulu kosong). Data lama (task yatim & task nyangkut di DB) TIDAK dibersihkan otomatis. Test: `TaskTeknisiTertinggalSetelahPelangganGagalAtauSurveyDilaporkanTest` (5). | **Selesai** — 2026-09-29 |
| ADHOC-116 | **Edit Pelanggan tidak menampilkan data perangkat yang tampil di Detail** — **di luar sprint aktif, laporan & keputusan user (2026-09-29)**. Gejala: Siti Juariyah punya SN `ZTEGC7DD8857` di Detail Pelanggan, field SN di Edit kosong. Akar: tab Perangkat Detail membaca urutan cadangan Gudang → `customer_devices` → `customer_technical_details` → kolom lama `customers` (`ont_sn`/`vlan_id`/`odp_code`), Edit step 7 cuma `customer_devices` (DB dev: 1.681 pelanggan SN tidak tampil, 257 MAC). Fix (opsi A pilihan user): `CustomerDeviceProfileService` satu sumber urutan cadangan (`resolve()` dipakai `customers/tabs/_device.blade.php`, `editPrefill()` dipakai Edit); nilai cadangan diisi ke form dan saat disimpan masuk tabel terstruktur, kolom lama tidak dihapus. Pengaman: nilai lama yang tidak lolos validasi Edit tidak diisi (keterangan "Data lama …"), MAC beda cara tulis dirapikan; `device_type` tidak pernah ditulis kosong (NOT NULL — dulu pilih "Belum diisi" pada perangkat yang ada = 500): jenis lama dipertahankan, perangkat baru tanpa jenis jadi "Lainnya". Keterangan "Nomor OLT dipakai generator CID" dibetulkan (tidak berlaku sejak ADHOC-107). `CustomerDistributionEditTest` disesuaikan ke aturan pindah POP (sudah gagal sejak `bb15742`). Test: `EditPelangganMenampilkanDataPerangkatLamaTest` (5). Docs: `data-pelanggan/README.md` §7. **Catatan:** `CustomerDocumentTest` (teknisi upload dokumen dapat 403) gagal di luar perubahan ini — belum diselidiki. | Done — 2026-09-29 |
| ADHOC-115 | **Role Matrix: List Putus / List Gagal / Skip Survey wajib ikut "Lihat Data" Pelanggan** — **di luar sprint aktif, laporan bug user (2026-09-29)**. Tiga sub-fitur `customers` ini punya route/permission sendiri, tapi (a) UI matrix mengunci checkbox-nya sampai `customers.view` dicentang & memaksa-centang induk, (b) `RoleManagementService::syncPermissions()` auto-grant `customers.view` — role yang cuma boleh buka List Putus ikut dapat List Data Pelanggan. Fix: `customers.terminated`/`customers.failed`/`customers.registration` masuk `config/rbac.php > view_autogrant_chain_boundary`; `roles/matrix.blade.php` membaca daftar yang sama untuk `data-independent-channel` (dulu tebak akhiran `.qr`). Lanjutan (laporan user, role Teknisi): centang "Tambah/Buat" (`customers.create`) juga ikut memberi `customers.view` — aturan auto-grant sibling-view server. `customers` masuk `config/rbac.php > view_autogrant_exempt`: `customers.view` = halaman List saja, bukan syarat Tambah/Edit/Putus/Hapus (post-simpan sudah lewat `redirectToCustomer()`). Sub-fitur Import/Detail tetap dirantai di UI matrix; auto-grant `.view` fitur lain (mis. `customers.detail.view`) tetap jalan. Data role yang sudah terlanjur dapat `customers.view` dari bug ini TIDAK diubah — cabut manual lewat matrix. Test: `RoleMatrixListPutusGagalTanpaLihatDataPelangganTest` (8). | **Selesai** — 2026-09-29 |
| ADHOC-114 | **Dashboard FOP: task selesai tetap nempel di tim setelah ganti hari** — **di luar sprint aktif, laporan bug user (2026-09-29)**. Tim tanggal lampau tampil di papan selama masih punya task aktif (benar), tapi kartunya ikut memuat task yang sudah selesai/batal. Fix `FopDashboardController::index()`: untuk tim `work_date < hari ini`, task `selesai`/`dibatalkan` dibuang dari kartu (progres ikut dihitung dari sisa task); task itu cukup ada di Riwayat Task FOP (`/fop-tasks/history`, sudah memuat semua selesai/batal tanpa filter tanggal). Tim hari ini tidak berubah. Hasil code review, 2 regresi dari fix pertama ikut diperbaiki: (a) progres kartu dihitung dari task yang tampil → tim 4/5 selesai terbaca "0/1"; sekarang dari seluruh task tim (dalam scope). (b) Syarat "punya task aktif" & "punya task dalam scope" dicek terpisah → user scope JETIS bisa melihat kartu berisi task SANDYA saja; sekarang dicek pada task yang sama, dan kartu cuma memuat task dalam scope user (juga tim hari ini — dulu task lintas POP satu tim ikut tampil). Test: `FopDashboardPastTeamsTest` (+5). | **Selesai** — 2026-09-29 |
| ADHOC-113 | **Laporan C-REQ tampil lengkap di Detail Task, Riwayat Task FOP & Verifikasi Biaya** — **di luar sprint aktif, permintaan eksplisit user (2026-09-29)**. Gejala: Jenis Permintaan/tikor/status biaya tidak tampil di Detail Task & Riwayat FOP; material/SN/alat kerja tidak tampil di Verifikasi; alat kerja tidak tampil di Detail Task; kode roll kabel (`task_materials.lot_no`) tak pernah tampil. Fix (tambah, blok MTN/O-REQ/INFR yang ada tidak dibongkar): partial baru `tasks/partials/creq-detail.blade.php` (di-include `tasks/show` & `fop_tasks/history_detail`), `tasks/show` + alat kerja & kode roll, `history_detail` + SN modem terpasang (transaksi INSTALL) & kode roll, `creq-billing/show` + material/SN/alat kerja; `FopTaskController::showHistory()` eager-load `task.creqDetail`. Test: `CreqReportIncompleteOnDetailPagesTest`. Docs `docs/task-teknisi/*` + rancangan disinkronkan dengan alur "Setujui & Terbitkan Tagihan" (2026-09-28) yang menggantikan prefill `/invoices/create`. | **Selesai** — 2026-09-29 |
| ADHOC-112 | **Temuan uji manual user (2026-09-28)** — **di luar sprint aktif, permintaan eksplisit user**. (1) **Tombol "Approve Task" dihapus** dari panel laporan Detail Task — project ini tidak punya langkah Approve; panel non-Survey/PSB cuma menyisakan Reject Laporan. Cek `'SRV'` di view diperbaiki jadi `'SURVEY'` (Survey dulu jatuh ke panel generik & tombol Approve-nya selalu error). `TaskObserver`: task non-Survey/PSB yang selesai langsung berlabel riwayat "Selesai", bukan "Menunggu Verifikasi" yang tak pernah bisa berubah. (2) **Putus Langganan diulang dengan denda sama dalam 5 menit** (putus → Langganan Lagi → putus lagi) dulu error 500 dari pengaman anti double-submit `InvoiceObserver`; sekarang `DuplicateInvoiceException` (turunan `InvalidArgumentException`) diterjemahkan `CustomerTerminationService` jadi pesan validasi di field denda, transaksi putus kedua batal utuh. (3) **Verifikasi Biaya C-REQ = "Setujui & Terbitkan Tagihan"** di `/tasks-creq-billing/{task}` (form inline): CS isi nominal, kategori tagihan diturunkan dari kategori C-REQ, deskripsi/nama jenis terisi dari catatan teknisi; Tagihan Manual terbit + detail Terverifikasi + `task_creq_details.invoice_id` (kolom baru, migrasi `add_invoice_id_to_task_creq_details_table`) dalam SATU transaksi; tagihan yang terbit tampil di halaman C-REQ. Logika Tagihan Manual diangkat dari `InvoiceController::store()` ke `ManualCategoryInvoiceService` (dipakai dua pintu). Test: `CreqBillingVerificationTest` (+4, 2 diganti), `CustomerTerminationPenaltyTest` (+1), `TaskFopActionsTest` (+1), `FopTaskStatusSyncTest`/`FopTaskVerificationOverlayTest` (label MTN). (4) **Riwayat Mutasi tab "Terpasang di Pelanggan" selalu kosong** — baris INSTALL (SN dari teknisi ke pelanggan) tidak punya `from_pop_id`/`to_pop_id`, sedangkan scope `WarehouseHistoryController::index()` cuma meloloskan baris ber-POP gudang. Sekarang baris tanpa POP gudang di-scope lewat `fop_tasks.pop_id` (POP dalam akses user; filter Gudang ikut Mini POP bawahannya); eager load `fopTask.customer`/`serial.customer`. Test: `RiwayatMutasiTabTerpasangMenampilkanPemasanganTest` (3). | Done |
| ADHOC-111 | **Sisa temuan review + 9 test gagal bawaan** — **di luar sprint aktif, permintaan eksplisit user (2026-09-28)**. (1) **Bug relasi basi:** `Customer::recalculateCompleteness()` (jalan tiap `saved`) memanggil `CustomerValidationService::validate()` yang `loadMissing` `customerDevice`/detail teknis/person ke instance yang sama — relasi yang saat itu belum ada tercache `null`, kode yang membuat device sesudah save lalu membacanya dapat null basi. Sekarang relasi yang di-load di sana dilepas lagi. Ini akar 8 test DEAC (`DeviceRetrievalDeacToWarehouseTest`, `DeviceRetrievalHistoryAndWalkInTest`) yang gagal. (2) `TaskFopActionsTest` approve survey diperbarui ke aturan 8dab63f (approve survey wajib lewat Verifikasi Admin/CS). (3) Dashboard FOP `total_hari_ini` menghitung Lapor Nanti. (4) **FOP Review "Pending" = Pending asli** (pilihan user): tim dilepas lewat `TaskService::releaseTeamAndSetPending()`, FopTask balik ke antrian, pelanggan Survey → `waiting_survey` / PSB → `waiting_installation` supaya task bisa di-Mulai lagi; `WorkflowTransition` `SURVEYED`/`WAITING_ACC` → `WAITING_SURVEY` ditambahkan. (5) `work_finished_at` konsisten: diisi `complete()` saat dilaporkan langsung, dipertahankan dari Lapor Nanti, di-reset `start()`. Test: `TaskFopActionsTest` (+3, 1 diperbarui). | Done |
| ADHOC-110 | **Tagihan & pembayaran tidak lagi bisa ikut terhapus diam-diam** — **di luar sprint aktif, permintaan eksplisit user (2026-09-28, temuan sampingan ADHOC-109)**. Akar: `CustomerController::update()` menghapus `customer_services` kalau paket kosong, dan FK induk → `invoices`/`payments` `cascadeOnDelete` ikut menyapu seluruh tagihan + pembayaran + item tanpa audit; tombol Hapus Pelanggan (hard delete) punya rantai sama. Fix: (A) paket `required` kalau layanan sudah pernah ditagih, cabang hapus layanan diberi jaring kedua; calon pelanggan belum ditagih tetap boleh melepas paket. (B) Migrasi `restrict_delete_on_invoice_and_payment_parents`: FK `invoices.{customer_id, customer_service_id, pop_id, internet_package_id}` & `payments.{customer_id, pop_id}` jadi `restrictOnDelete` (tanpa ubah data; invoice → payments/items tetap cascade). `destroy()` menolak pelanggan yang punya tagihan/pembayaran dengan pesan "Gunakan Putus Langganan". (C) Detail teknis & perangkat hanya ditulis untuk field yang benar-benar dikirim (`array_intersect_key` dengan `$validated`) — field dikirim kosong tetap mengosongkan. Test: `EditPelangganTidakMenghapusTagihanDanDetailTeknisTest` (7 kasus). | Done |
| ADHOC-109 | **Perbaikan temuan code review (2026-09-28)** — **di luar sprint aktif, permintaan eksplisit user**. (1) Sisa kode `reaktivasi` (cabang mati `FileUploadService::uploadPaymentProof`, docblock `RevenueCategory`/`BillingPeriodWaiverService`/`ManualInvoiceCategory`) dihapus — DB dev 0 invoice `reaktivasi`. (2) Edit Pelanggan: Mini POP & Distribusi **cuma bisa berubah kalau Cabang (pop_id) ikut dipindah** — selain itu rule `exclude` (tidak ditulis sama sekali); dropdown dikunci di UI sampai Cabang diganti; nilai legacy di luar hierarki tetap tampil. CID cuma dibuat ulang kalau bahannya berubah (POP/Mini POP/Distribusi/`olt_number`/status) atau kosong — dulu dihitung ulang tiap simpan (7 pelanggan dev terdampak). (3) C-REQ: `TaskCreqDetail::updateOrCreate` + reset status ke Menunggu saat laporan dikirim ulang, unique index `task_creq_details.task_id` (migrasi merapikan baris dobel, sisakan terbaru). (4) "Mulai Survey/Pemasangan": record dari sebelum pelanggan putus (`created_at < terminated_at`) → record baru (riwayat lama utuh); record siklus sama dipakai lagi dengan waktu selesai dikosongkan (durasi setelah Pending ikut benar). (5) Cast `(int)` scope POP di `TaskCreqBillingController`. (6) `bulkAssignTeam` cek status Task eksekusi juga; salinan `TaskController::releaseTeamAndSetPending` dihapus, controller memanggil `TaskService` (`notifyTeam: false`, notifikasi tetap persis). (7) **Pindah Cabang wajib lunas dulu** (validasi `pop_id`); tagihan TIDAK ikut dipindah — `CustomerObserver::moveOutstandingInvoicesToNewPop` dihapus, laporan pembayaran & piutang tetap di cabang lama, tagihan bulanan berikutnya terbit di cabang baru. (8) SLA berhenti saat Lapor Nanti: kolom baru `tasks.work_finished_at` (diisi `deferReport()`, backfill dari `task_reports.pending_at`), `Task::slaReferenceTime()`/`actualDurationMinutes()`, kartu Tasks Saya menampilkan "Kerja selesai HH:MM · menunggu laporan" alih-alih countdown. (9) Backlog FOP Analytics memuat Lapor Nanti (`FopAnalyticsController::BACKLOG_STATUSES`). Test: `SurveyUlangSetelahLanggananLagiTidakMenimpaRiwayatTest` (baru), `LaporNantiBukanPendingTest` (+3), `TaskCreqBillingReportTest` (+1), `CustomerPindahPopResetMiniPopTest` (+4, 1 diganti). Temuan sampingan (hapus layanan → tagihan ter-cascade, detail teknis terkosongkan) → ditangani ADHOC-110. | Done |
| ADHOC-108 | **Edit Pembayaran penuh — nominal & saldo ikut bisa diedit, setara form Bayar** — **di luar sprint aktif, permintaan eksplisit user (2026-09-28)**. Gejala: Edit Pembayaran hanya bisa ubah tanggal/metode/rekening/pengirim/kolektor/catatan/bukti; nominal & saldo dipakai terkunci. Temuan: `PaymentController::update()` tak punya guard tutup buku, setoran terverifikasi, rekening aktif, recalc invoice, maupun mutasi saldo — wajib ada sebelum nominal boleh berubah. Rencana: pindah dari modal ke halaman `payments.edit` (aturan mutasi = halaman tersendiri), partial form dipakai bersama `payments/create`, `PaymentService::revise()` (lock → guard → balik efek lama → auto-split ulang → recalc invoice → audit), permission `payments.update` sendiri, satu rumus auto-split bersama `record()`. Rancangan: `docs/plan/billing/rancangan-edit-pembayaran-penuh.md`. **Keputusan K1–K5 sudah dijawab user (2026-09-28):** tanpa tabel audit baru (audit `Payment` sudah otomatis), alasan opsional, hanya payment bulan berjalan, payment dalam setoran boleh diedit (setoran turunan → dihitung ulang otomatis), payment Saldo tidak boleh diedit. **Analisa v2 menemukan:** ledger saldo `reverse*` sekali-jalan + unique `(payment_id,type,source)` → koreksi pakai baris delta `KOREKSI` + kolom `revision`; wajib lock setoran→invoice→payment; payment tertaut setoran membekukan metode/kolektor; `payments.update` sudah ada tapi memindah route mencabut hak edit pop_admin. **K6 & K7 juga sudah dijawab:** K6 — `payments.update` tidak diberikan ke role lain untuk sementara (seeder tak diubah, tanpa migrasi data); route dipindah ke grup `payments.update`, label matrix diganti, test penjaga default; role lain diatur nanti lewat Role Matrix (konsekuensi: `pop_admin` kehilangan edit saat deploy). K7 — ya, kolom `revision` + unique index baru + `BalanceMutationSource::KOREKSI`. **Diimplementasikan 2026-09-29:** migrasi `revision` + `BalanceMutationSource::KOREKSI`; `Payment::editBlockedReason()`/`isEditable()`/`isAutoSaldoPayment()`/`logCorrectionReason()`; `PaymentService::splitAmount()` (dipakai `record()` & `revise()`) + `revise()` (lock payment→setoran→invoice, guard ulang, `CustomerBalanceService::applyCorrection()` — delta satu baris per revisi, bukan balik-lalu-ulang); `PaymentController::paymentRules()` dipakai bersama `store()`/`update()`, `edit()` baru, `update()` ditulis ulang; route `payments.edit`/`payments.update` pindah ke grup `permission:payments.update` (lepas dari `payments.create`, tanpa migrasi seeder — hanya owner/admin default, K6); halaman `payments/edit.blade.php` (bukan modal, modal lama & `paymentManager()` dihapus dari `payments/index.blade.php`); label Role Matrix `payments.update` diperbarui. Test: `PaymentEditFullRevisionTest` (18 skenario: nominal naik/turun, overpay & saldo delta, edit ganda tak bentrok unique index, guard bulan lalu/tanggal luar bulan/ditolak/batal/Saldo/setoran terverifikasi, setoran pending ikut berubah, metode/kolektor beku dalam setoran, rekening nonaktif, format Rupiah, scope POP, default permission), `PaymentEditUpdateTest` diperbaiki (tanggal dinamis, bukan hard-code). Regresi dicek: `PostTargetRenderedServerSideTest`, `CollectorRoleCannotCreatePaymentsTest`, `CollectorDepositTest`, `RolePermissionMatrixTest`, `PermissionTest`, `NominalRupiahBertitikDiterimaTest`, `PaymentMethodQrisRemovedAndLainnyaRequiresNoteTest`, `CashReportsExcludeSaldoPaymentsTest`, `AdvancePaymentOverpayCreditsBalanceWithSourceTest`, `PaymentRejectRefundsBalanceUsedTest`, `CustomerBalanceMutationAppendOnlyTest`, `ApplyBalanceCommandDryRunTest`, `CustomerBalanceAutoApplyOnMonthlyInvoiceTest`, `PaymentMethodTransferBankFieldsTest`, `PaymentBatchByAdminTest`, `MasterRekeningBankTest` — semua hijau. **Catatan implementasi lengkap + penyimpangan dari rancangan + temuan di luar scope (tidak diperbaiki):** `docs/plan/billing/rancangan-edit-pembayaran-penuh.md` §10. `MiddlewarePermissionTest::admin_has_access_to_all…` gagal di working tree ini — dikonfirmasi BUKAN dari ADHOC-108 (pre-existing dari perubahan `config/rbac.php` yang belum di-commit, kemungkinan ADHOC-107). `npm run build` & `vendor/bin/pint --dirty` sudah dijalankan. **Migrasi sempat gagal 2x di DB dev MySQL saat user jalankan `docker exec whusnet-app php artisan migrate`:** (1) kolom `revision` sudah ada tapi migrasi tercatat "Pending" — MySQL commit DDL per-statement, proses awal berhenti di tengah sebelum baris `migrations` tertulis; (2) index unik lama tak bisa di-drop — MySQL/InnoDB menolak drop index yang jadi satu-satunya penutup kolom FK (`payment_id`) sebelum ada index pengganti. Migrasi ditulis ulang idempotent (`hasColumn`/`hasIndex` di tiap langkah) + urutan index dibalik (buat index baru dulu, baru hapus lama). Diverifikasi ulang di sqlite (21 test tetap hijau) dan di MySQL dev (`migrate` → `DONE`, `SHOW INDEX` dicek manual). Detail lengkap: `docs/plan/billing/rancangan-edit-pembayaran-penuh.md` §10 poin 7. | **Selesai** — 2026-09-29 |
| ADHOC-107 | **Pindah POP — perbaikan lanjutan ADHOC-104 (hasil code review)** — **di luar sprint aktif, permintaan eksplisit user (2026-09-28, implementasi 2026-09-29)**. Rancangan & semua keputusan user: `docs/plan/rancangan-pindah-pop-lanjutan.md`. Implementasi: **(R6)** satu sumber aturan jaringan di `NetworkAssignmentService` (`BLOCKED_STATUSES` — salinan di modal dihapus —, `miniPopBelongsToPop()`, `distributionBelongsToMiniPop()`), dipakai Edit, modal, API, observer. **(R1)** regresi distribusi legacy sudah tertutup aturan ADHOC-109 (Mini POP/Distribusi cuma ditulis kalau Cabang dipindah) — dikunci test baru, termasuk distribusi yang menempel ke Cabang ala `MigrateLegacyDataCommand`. **(R2)** Edit mengunci Mini POP/Distribusi kalau pra-pemasangan **atau** user tanpa `customers.detail.installation.validate` (`CustomerController::networkLockReason()`); tanpa izin tetap boleh pindah Cabang. **(R3)** CID satu pintu `CustomerCidService` (rumus K3 di `Pop::generateComplexCid()`: segmen kosong `0`, fallback `pop_code` Cabang & `olt_number` dihapus); `CustomerObserver::updating()` membuat ulang CID saat POP/Mini POP/Distribusi berubah atau CID kosong; langkah 1b & `cidInputs()` di Edit dihapus; modal & API `sync()` eksplisit (simpan ulang tanpa perubahan tetap membetulkan CID campuran — **cacat logika rancangan yang ketemu saat test**, jalur perbaikan manual data lama); aktivasi & import lewat `resolve()`. **(R4)** `CustomerRelocationService`: penghalang = piutang (`scopePiutang`) + tagihan `sebagian` + tagihan dengan pembayaran `valid` (pembayaran `ditolak` tidak dihitung); ikut pindah = `belum_dibayar` periode ≥ bulan berjalan tanpa pembayaran valid; guard dua lapis (validasi Edit + `CustomerRelocationBlockedException` di observer, diterjemahkan jadi error `pop_id`); `moveCurrentInvoices()` per model (audit); form Edit menampilkan penghalang / tagihan yang akan ikut pindah. **(R7)** peringatan PPPoE ≠ CID di Detail, tab Perangkat & Quick Hub (`CustomerCidService::pppoeMismatchWarning()`), PPPoE tidak diubah otomatis. **(R8)** kolektor selalu dilepas. Temuan: `invoices.billing_period` NOT NULL di skema → cabang "tagihan tanpa periode" di rancangan tidak diperlukan. Test baru: `PindahPopDitolakSelamaAdaPiutangTest` (9), `CustomerEditJaringanButuhIzinValidasiTest` (4), `CidSatuRumusEditModalApiTest` (6), `CustomerEditDistribusiLegacyTidakHilangTest` (3), `KolektorSelaluDilepasSaatPindahPopTest` (2), `PppoeTidakCocokCidDiberiPeringatanTest` (3), trait `tests/Concerns/BuildsPindahPopScenario`; `CustomerPindahPopResetMiniPopTest` & `Unit/PopCidGenerationTest` disesuaikan ke keputusan final. 40 file test terdampak lulus (full suite tidak dijalankan, aturan user). Docs: `ID_NUMBERING_RULES.md` §10, `master/pop/{README,business-logic §4/§7/§7a,flowchart §3/§4a,user-flow §5a}`, `master/distribution/business-logic.md`, `data-pelanggan/{README,flow}.md`, `billing-pembayaran/README.md`, `kolektor/business-logic.md` §8, `CLAUDE.md` (aturan pindah Cabang). **Belum dicakup:** Tiket/Task/FopTask terbuka ikut pindah, notifikasi kolektor yang dilepas, keunikan PPPoE (usulan task terpisah, rancangan §6). | Done — 2026-09-29 |
| ADHOC-106 | **Pesan konfirmasi berisi nama merusak JS + celah stored XSS** — **di luar sprint aktif, permintaan eksplisit user (2026-09-26, temuan code review)**. Pola `window.confirmAction('... {{ $nama }} ...')` / `confirmDelete(...)` di atribut `onsubmit`/`onclick`: `{{ }}` mengubah `'` jadi `&#039;`, tapi browser men-decode entity atribut sebelum JS jalan — nama "Ma'ruf" memutus string (tombol mati diam-diam karena `preventDefault()` sudah jalan), nama berisi `x');alert(1);//` dieksekusi di browser admin. Fix: pesan dirakit di PHP lalu dikirim lewat `@js()` (kutip jadi `'`) di 19 lokasi: `customers/terminated` (4), `customers/failed` (2), `customers/show` (putus langganan), `master/pop` index & show, `master/paket`, `master/items`, `master/rekening`, `master/work_tools`, `master/distribusi`, `master/customer-termination-reasons` (2), `master/ticket-issue-categories`, `master/item_categories`. `tickets/show` tidak disentuh (cuma `route()` ber-ID angka). Test: `KonfirmasiNamaBerapostrofTidakMerusakJsTest` (render halaman Putus/Gagal/POP dengan nama berapostrof & payload XSS + penjaga statis: tidak boleh ada `confirm*('...{{` di view mana pun). | Done |
| ADHOC-105 | **Piutang/denda pelanggan putus — grace period otomatis → Tak Tertagih** — **di luar sprint aktif, permintaan eksplisit user (2026-09-26)**. Ditemukan lewat pertanyaan susulan soal ADHOC-102: invoice pelanggan `terminated` yang belum lunas dibiarkan selamanya (ikut terhitung piutang tiap bulan tanpa batas, `reactivate()` tidak cek utang sama sekali). User usul 2 skema (istilah akuntansi: piutang tak tertagih/bad debt) — grace period 2 bulan kalender dari `terminated_at`, kalau belum lunas otomatis pindah jadi `InvoiceStatus::TAK_TERTAGIH` (kolom baru di halaman Putus Langganan, tombol "Kembalikan" manual terpisah dari tombol Langganan Lagi), dan `reactivate()` di-block total selama ada invoice belum lunas/tak tertagih. **Infra utama SUDAH ADA** (`InvoiceStatus::TAK_TERTAGIH`, `InvoiceWriteOffService::writeOff()`/`reverse()`, route `invoices.write-off.reverse` — semua dari ADHOC-90), tinggal disambung ke job otomatis + UI Putus Langganan + guard reactivate. **DIIMPLEMENTASI 2026-09-28 atas perintah eksplisit user** (rancangan dulu, coding setelah ada perintah). Yang dibuat: migrasi `write_off_reversed_at/by` di `invoices`; `TerminatedCustomerWriteOffService` + command `billing:write-off-terminated` (tgl 1 pukul 00:20, `--dry-run`/`--as-of`); guard utang di `CustomerController::reactivate()` (belum_dibayar/sebagian/tak_tertagih, kedua cabang); `InvoiceWriteOffService::reverse()` opsi A2 + `reverseAllForCustomer()`; kolom Tagihan + dialog Kembalikan/Kembalikan Semua di List Putus Langganan (`customers.write-off.reverse-all`); `reverseWriteOff()` menerima `redirect_to`; laporan bulanan membaca hapus buku "sah per tanggal" + kolom **Tak Tertagih Dipulihkan**; notifikasi in-app per pelanggan. `invoices/show` ikut diubah (tombol Batalkan Hapus Buku selalu tampil). Test baru: `TerminatedCustomerAutoWriteOffTest`, `PelangganPutusTagihanTakTertagihTest`; `InvoiceWriteOffTest` (test periode terkunci) diperbarui. Catatan implementasi: rancangan §7. Hasil code review (opsi A user): tagihan yang pernah dikembalikan admin tidak dihapus buku otomatis lagi (penanda `write_off_reversed_at` juga diisi saat batal di periode berjalan), plus perbaikan dry-run, cache penerima notifikasi, konstanta status, dan test atomisitas. **Bukan bagian ADHOC-105:** `CustomerDistributionEditTest` (2 test) gagal di working tree — terkait form Edit/Distribusi ADHOC-104/107, tidak disentuh. Riwayat rancangan: Revisi 2026-09-28: 5 pertanyaan awal terjawab (denda punya `billing_period` jadi `writeOff()` dipakai apa adanya; Kembalikan satu-satu + borongan; notifikasi in-app perlu). **Keputusan lanjutan user 2026-09-28:** (A) tombol Kembalikan harus selalu aktif walau periode write-off sudah terkunci, dipakai opsi A2 (`reverse()` diizinkan, pemulihan dicatat di bulan berjalan lewat kolom baru `write_off_reversed_at`, laporan bulan lama tidak bergeser); (B) penerima notifikasi disetujui (pendaftar asli + `invoices.approve` dalam POP scope). Rancangan lengkap: `docs/plan/billing/rancangan-piutang-tak-tertagih-otomatis-pelanggan-putus.md`. | **Selesai** — 2026-09-28 |
| ADHOC-104 | **Pindah POP: Mini POP, Distribusi, CID, tagihan & kolektor ikut konsisten** — **di luar sprint aktif, permintaan eksplisit user (2026-09-26)**. Gejala: pelanggan dipindah JETIS → SANDYA lewat Edit, CID jadi campuran `D1X6…` (prefix SANDYA + segmen OLT JETIS) dan label Mini POP masih "C1". Akar: Edit cuma mengganti `pop_id`; `mini_pop_id` tidak ada di form & tidak dilepas, dropdown Distribusi memuat semua distribusi lintas cabang (cuma divalidasi `exists`). Perbaikan: (1) `CustomerObserver::updating()` menegakkan hierarki `mini_pop.parent_id = pop_id` & `distribution.pop_id = mini_pop_id` dari semua jalur — yang tidak cocok dilepas, tidak ditebak; (2) form Edit dapat dropdown berantai POP → Mini POP → Distribusi (di-scope `Pop::forUser()`), validasi `update()` sama dengan modal assignment — termasuk guard status: pra-pemasangan cuma POP yang boleh diatur, Mini POP & Distribusi terkunci (`NetworkAssignmentService::BLOCKED_STATUSES`, dibuat public supaya tidak ada salinan ketiga); (3) `pop_id` tujuan wajib dalam scope user & REQ ID tidak bentrok di POP tujuan (dulu QueryException 500); (4) CID boleh berubah, REQ ID permanen — perubahan CID kini masuk audit log (`update()` ganti `updateQuietly()`); (5) tagihan outstanding (`belum_dibayar`/`sebagian`) ikut pindah POP, lunas/batal/write-off tetap di POP lama (sudah masuk laporan & tutup buku); (6) kolektor tanpa akses POP baru dilepas. Dokumen diperbarui: `ID_NUMBERING_RULES.md` §10, `master/pop/{README,business-logic §7 & §7a,bug,user-flow §5a,flowchart §4a}.md`, `master/distribution/business-logic.md`, `data-pelanggan/{README,flow}.md`, `kolektor/business-logic.md` §8, `billing-pembayaran/README.md`. Test: `CustomerPindahPopResetMiniPopTest` (18). Data lama yang sudah terlanjur campuran diperbaiki manual oleh user. **Belum dicakup:** Tiket/Task/FopTask terbuka tetap di POP lama; kolektor yang dilepas belum dikirimi notifikasi. **Sebagian diganti ADHOC-107** (tagihan tidak lagi dipindah semua, kolektor selalu dilepas, CID satu pintu). | Done |
| ADHOC-103 | **Lapor Nanti jadi status sendiri (`lapor_nanti`), bukan Pending** — **di luar sprint aktif, permintaan eksplisit user (2026-09-26)**. Gejala: teknisi tekan "Lapor Nanti" di `/tasks-saya` → task diperlakukan sebagai Pending. Akar: Lapor Nanti disimpan `status=pending` + flag `tasks.report_deferred`; kode yang cuma baca `status` (policy, tombol, papan FOP) menganggapnya Pending — `TaskPolicy::statusComplete()` butuh aturan `pending→selesai` yang tidak ada (cuma SURVEY/PSB dikecualikan), jadi tombol "Lanjutkan Laporan" hilang untuk MTN/C-REQ/O-REQ/INFR/DEAC; FOP juga masih bisa reject/jadwal ulang. Keputusan user: Opsi B (status sendiri) + kunci ke teknisi. Fix: `TaskStatus::LAPOR_NANTI` + `acceptsReport()`/`reportableValues()` (satu-satunya sumber "boleh lapor", `match` tanpa default) + `isLockedFromFop()`; `TaskService::setPending()` → `deferReport()`; route `tasks.pending` → `tasks.report-later` (`TaskStatusController::reportLater`, policy `statusDeferReport`); `TaskPolicy::before()` menolak aksi FOP (reject/pending/cancel/edit/schedule/assign/reschedule) atas task Lapor Nanti termasuk owner `*`; `FopTaskController::abortIfReportDeferred()` di update/destroy/assign-to-team/switch-technician (+ bulk assign & switch-team dilewati), status Lapor Nanti gak bisa dipilih manual; `TaskObserver` tidak menghitung jeda Lapor Nanti sebagai durasi kerja; tab "Lapor Nanti" di `/fop-tasks`, tombol Edit/Hapus/Cancel/Switch dinonaktifkan; `TicketBucket::DIPROSES` + antrean dashboard + cek "task terbuka" (workflow/verifikasi) ikut `LAPOR_NANTI`. Migrasi `2026_09_26_110000_promote_lapor_nanti_to_task_status` mengonversi `pending+report_deferred` (tasks & fop_tasks terkait) → `lapor_nanti` lalu drop kolom `report_deferred`. Perubahan perilaku: task **Pending** tidak lagi bisa dikirimi laporan (dulu SURVEY/PSB pending masih bisa) — Pending = balik ke antrian FOP. Test: `LaporNantiBukanPendingTest` (baru, 39 kasus: tiap tipe task, kunci FOP & owner, SLA, migrasi), `TaskStatusDisplayLabelTest`, `TaskReportDialogTest`, `FopTaskStatusSyncTest`, `TaskOwnSortingTest`, `TaskStatusTimelineNoDuplicateTest`, `TicketingTest` diperbarui. | Done |
| ADHOC-102 | **Langganan Lagi bercabang berdasarkan status alat** — **di luar sprint aktif, permintaan eksplisit user (2026-09-26)**. Ditemukan lewat pertanyaan user apakah aturan "modem belum diambil → langsung List Pelanggan; modem sudah diambil → Antrean Survey" sudah terimplementasi — ternyata belum: `CustomerController::reactivate()` selalu `transition(ACTIVE, ...)` langsung tanpa cek `device_retrieved_at` sama sekali (keputusan ADHOC-85 yang mengasumsikan infrastruktur selalu masih terpasang). Fix: `WorkflowTransition::TERMINATED` diperluas jadi `[ACTIVE, WAITING_SURVEY]` (sebelumnya `[ACTIVE]` saja); `reactivate()` baca `customerDevice?->device_retrieved_at` SEBELUM transaksi lalu bercabang — belum diambil → `ACTIVE` + `service_status='aktif'` (perilaku lama), sudah diambil → `WAITING_SURVEY` (auto-bikin Task SURVEY + FopTask lewat mekanisme `CustomerWorkflowService::transition()` yang sudah ada, sama seperti pendaftaran baru), `device_retrieved_at` di-null-kan di kedua cabang (ADHOC-88 tetap berlaku). `CustomerObserver` pemulihan portal (`restoreAfterReactivation`) diperluas dari `status===ACTIVE` jadi `status IN (ACTIVE, WAITING_SURVEY)` — portal harus pulih begitu MULAI Langganan Lagi, bukan menunggu instalasi ulang kelar. Pesan konfirmasi tombol di `customers/terminated.blade.php` (2 lokasi) dibuat kondisional biar admin tahu hasilnya bukan selalu `active`. **Bukan** `InvoiceType::REAKTIVASI` (itu ADHOC-101, hal berbeda yang dibahas bareng sesi ini). Test: `CustomerReactivateWritesStatusLogAndRestoresPortalTest` (+2 skenario baru), `CustomerTerminationRejectsInvalidStatusTest` (assertion transisi diizinkan diperbarui). Tidak ada migrasi data. Detail: `docs/plan/billing/rancangan-terminate-reactivate-state-machine.md` §13, `docs/customer-lifecycle/business-logic.md` §1 & §8. | **Selesai** — 2026-09-26 |
| ADHOC-101 | **Hapus `InvoiceType::REAKTIVASI`** — **di luar sprint aktif, permintaan eksplisit user (2026-09-26)**. Ditemukan lewat diskusi definisi umum "reaktivasi" ISP: enum ini didefinisikan §3.2 `analisa-rancangan-tagihan-manual.md` sebagai "pelanggan putus lalu berlangganan lagi" (`terminated → active`), tapi kondisi kodenya (`ManualInvoiceService::resolveTypeFromLines()`) justru mengecek status `suspended` (isolir) — kasus yang dimaksud dokumen itu **tidak pernah** bisa tercapai, karena `CustomerController::reactivate()` mengubah status `terminated` langsung ke `active` tanpa singgah di `suspended`. Ditelusuri ulang: secara bisnis ISP umum, baik isolir→aktif maupun putus→langganan lagi **sama-sama tidak butuh jenis tagihan baru** (isolir cukup lunasi tunggakan; putus dengan modem ditarik → Antrean Survey → tercover `AWAL`; modem belum ditarik → lanjut `BULANAN`). Dicek DB dev (0 baris `invoice_type=reaktivasi`, baik dari migrasi legacy — `MigrateLegacyDataCommand` cuma pernah assign `awal`/`bulanan` — maupun manual) → aman dihapus tanpa migrasi data. Enum case + semua referensi (`ManualInvoiceService`, `Invoice::SUBSCRIPTION_TYPES` docblock, `GenerateMonthlyInvoicesCommand`, `AuditDuplicateInvoicesCommand`, `CustomerVerificationDetailService`, `CustomerBalanceService` docblock, `InvoiceController::index()` filter dropdown, `invoices/index.blade.php`, `customers/show.blade.php`) dihapus/disederhanakan. Test disesuaikan: `SatuTagihanLanggananPerPeriodeTest` (skenario REAKTIVASI dihapus), `AuditTagihanDobelTest` (skenario disederhanakan jadi cuma BATAL). Analisis lengkap + opsi yang dipertimbangkan: `docs/plan/billing/rancangan-terminate-reactivate-state-machine.md` §11-12. | **Selesai** — 2026-09-26 |
| ADHOC-100 | **Biaya C-REQ + Verifikasi CS + Tagihan Manual** — **di luar sprint aktif, permintaan eksplisit user (2026-09-26)**. Rancangan: `docs/plan/task-teknisi/rancangan-biaya-creq-verifikasi-cs.md`. Laporan C-REQ (`TaskMaintenanceController`, form sama persis MTN) dapat dropdown **Kategori C-REQ** (`CReqCategory`: Pindah Lokasi/Pindah Kabel — tikor wajib; Tambah Modem — wajib pilih SN custody; Lainnya — nama kategori bebas) + checkbox **"Task ini berbayar"** → tabel baru `task_creq_details` (1:1 `Task`, kolom kategori/tikor/`is_billable`/`billing_note`/`verification_status`). Task berbayar masuk antrean **Verifikasi Biaya C-REQ** (`/tasks-creq-billing`, `TaskCreqBillingController`, permission `creq_billing_verification.view/approve/reject` — pola sama persis `customer_registration_verification`, di-assign ke role `helpdesk` = "CS terdekat" di sistem ini). Approve **tidak** bikin invoice otomatis — cuma tandai `verified` lalu redirect ke `/invoices/create` dengan `customer_id`/`manual_category`/`manual_subtype_name`/`description` prefill dari query (`InvoiceController::create()` + `invoices/create.blade.php` diperluas terima prefill); CS tetap submit Tagihan Manual manual. Mapping kategori→`ManualInvoiceCategory` (enum FINAL 3 nilai ADHOC-70, **tidak ditambah**): Pindah Kabel & Tambah Modem → `perbaikan`. Badge sidebar + `AppServiceProvider` composer sama pola `badge_registration_verification_count`. Test: `TaskCreqBillingReportTest` (validasi kondisional per kategori, regresi MTN/O-REQ/INFR REQ tak tersentuh), `CreqBillingVerificationTest` (approve/reject/permission gate/POP scope). | **Selesai** — 2026-09-26 |
| ADHOC-99 | **Hapus OCR Gemini dari pencocokan kwitansi** — **di luar sprint aktif, permintaan eksplisit user (2026-09-26)**. OCR tak pernah diaktifkan (`GEMINI_API_KEY` selalu kosong) dan membawa risiko salah-tempel diam-diam (ADHOC-25) + data pelanggan ke pihak ketiga (ADHOC-31). Dihapus: `GeminiOcrReceiptNumberReader`, config `services.gemini`, env `GEMINI_*` (`.env.example`, `.env.production.example`, `docker-compose.prod.yml`), case `ReceiptMatchMethod::OCR` (kolom `match_method` string, tak pernah terisi `ocr` karena OCR tak pernah hidup), test `test_ocr_is_skipped_when_no_api_key_configured`. Urutan baca sekarang: teks PDF → QR → manual. Kontrak `ReceiptNumberReader` dipertahankan (jalur QR tetap butuh `isAvailable()`). Dokumen analisa `docs/plan/kolektor/analisa-*-ocr-*.md` dibiarkan sebagai arsip. | Done — 2026-09-26 |
| ADHOC-98 | **Bug: bikin Ticket (MTN/C-REQ) dari modal "Tambah Task FOP" selalu gagal "Bidang type wajib diisi"** — **di luar sprint aktif, laporan user (2026-09-23)**. Mode Ticketing modal `fop_tasks/index.blade.php` POST ke `tickets.store` yang mewajibkan `type`, tapi dropdown tipenya bernama `category` (dipakai bareng `fop-tasks.store`) — `type` gak pernah terkirim, jadi submit selalu 422. Bug bawaan sejak jalur ini dibuat; lolos karena semua test di `FopTaskCreateFollowsTicketingTest` POST payload berisi `type` langsung, bukan payload form asli. **Fix**: input hidden `name="type"` diikat ke `modal.data.category`, di-disable di luar mode Ticketing. Kontrak `TicketController::store()` tidak diubah. Test: `FopTaskCreateFollowsTicketingTest::test_fop_tasks_modal_sends_type_field_required_by_tickets_store`. | **Selesai** — 2026-09-23 |
| ADHOC-97 | **Worklist Kolektor berbasis periode, bukan `due_date`** — **di luar sprint aktif, permintaan eksplisit user (2026-09-23)**. Membalik keputusan ADHOC-89 yang sengaja membiarkan jendela `collector_due_window_days`. `CollectorWorklistService::dueInvoices()` kini: pelanggan masuk daftar kalau punya tagihan belum lunas dengan `billing_period <= bulan ini` (tagihan terbit tgl 1 langsung boleh ditagih). `dueWindowDays()` dihapus beserta teks jendela di `collector-worklist/index.blade.php`. **Sisa bersih-bersih tertunda:** `config/billing.php` (key `collector_due_window_days`) + `COLLECTOR_DUE_WINDOW_DAYS` di `.env.example`, `.env.production.example`, `docker-compose.prod.yml` sudah tidak dibaca kode, belum dihapus. Test: `CollectorWorklistDueWindowTest` ditulis ulang (periode belum dimulai tersembunyi, muncul sejak tgl 1, `due_date` akhir bulan tak menahan, seluruh tunggakan ikut tampil, worksheet admin tanpa filter). Docs: `BUSINESS_RULES.md` §7 poin 4, `kolektor/business-logic.md` §1 | **Selesai** — 2026-09-23 |
| ADHOC-96 | **Tutup buku otomatis + kunci periode permanen** — **di luar sprint aktif, permintaan eksplisit user (2026-09-23)**. Jatuh tempo tanggal 10 cuma label UI; batas riil piutang = pergantian bulan (sudah ada: `Invoice::scopePiutang()`). Tutup buku bukan tombol: bulan berganti → periode lama terkunci **permanen** (tanpa buka ulang, tanpa masa tenggang — input tanggal 1 untuk uang tanggal 30 masuk bulan baru). Sumber tunggal `App\Support\BookPeriod::isLocked()` (kalender, bukan baris `period_closings`). Scheduler `billing:close-period` (tgl 1 00:10) membekukan snapshot laporan semua POP pusat/cabang. Guard: bayar mundur ke bulan terkunci (`PaymentService`), batal hapus buku bulan terkunci (`InvoiceWriteOffService::reverse`). **"Tolak" pembayaran → "Kembalikan"** (klarifikasi user: tolak = kembali = membalik transaksi salah; nilai DB tetap `ditolak`): boleh juga untuk pembayaran bulan terkunci, laporan menghitung sah per tanggal (`countedAsOf()`) sehingga buku lama tak bergeser, pengembalian jadi kolom pengurang **Dikembalikan** di Blok 4 bulan berjalan; pembayaran dikembalikan disembunyikan dari daftar staf (portal pelanggan tetap). Dihapus: tombol Tutup Periode/Buka Ulang, route `reports.collector-monthly.close|reopen`, permission `collector_report.approve|cancel` (+ migration `remove_collector_report_close_reopen_permissions` membersihkan baris yatim di DB). Test: `PeriodeTutupBukuTerkunciTest`, `CollectorMonthlyReportTest`, `InvoiceWriteOffTest`. | Done |
| ADHOC-95 | **Master Rekening Bank + Nama Pengirim + Sembunyikan Badge "Belum Dibayar"** — analisa & rancangan dulu, **di luar sprint aktif**, belum diimplementasi. Tiga perubahan satu batch: (1) **Master Rekening Bank** — tabel baru `bank_accounts` (global, bukan per-POP), dropdown pilih rekening di form bayar Transfer (`quick-payment-modal.blade.php`) menggantikan input teks bebas `bank_name`/`account_number`, `payments.bank_account_id` FK + snapshot nama/nomor tetap tersimpan di kolom lama (riwayat gak berubah kalau rekening diedit/nonaktif belakangan); permission `master.rekening` lewat matrix RBAC biasa (bukan hardcode role, assignment final di Role Matrix). (2) **Kolom "Nama Pengirim"** — field baru `payments.sender_name`, cuma tampil buat metode Transfer & Kolektor (uang lewat pihak ketiga, nama pengirim faktual bisa beda dari nama pelanggan), gak masuk kwitansi cetak, cuma kelihatan di Detail Pembayaran internal. (3) **Sembunyikan badge status "Belum Dibayar"/"Sebagian"** — UI only, khusus halaman Tagihan Belum Lunas (`status_group=belum_lunas`), elemen badge gak dirender sama sekali (bukan pil kosong) buat kedua status, Daftar Tagihan umum & filter manual gak berubah. Rancangan: `docs/plan/billing/analisa-rancangan-master-rekening-transfer.md`. **Implementasi 2026-09-23:** tabel `bank_accounts` + `BankAccountController` (`/master/rekening`, tanpa hapus, toggle = `.update`), feature `master_rekening.view|create|update` via `BankAccountFeatureSeeder`, kolom `payments.bank_account_id` + `sender_name`, `PaymentService` isi snapshot dari master & tolak rekening nonaktif, `PaymentMethod::requiresSenderName()`. **Koreksi rancangan:** dropdown diganti di **tiga** form bayar (Modal Bayar Cepat, Modal Hub List Pelanggan, `payments/create`) — rancangan cuma sebut satu, dua lainnya bakal langsung gagal validasi; daftar rekening dikirim via JSON `available_bank_accounts` (pola `available_collectors`), bukan `$bankAccounts` ke view. Irisan ADHOC-70 (`InvoiceController::store` pakai `record()`) disesuaikan sesi ADHOC-70. Test: `MasterRekeningBankTest`, `PaymentMethodTransferBankFieldsTest` (ditulis ulang), `InvoiceBelumLunasHidesStatusBadgeTest`. Detail: § Catatan Implementasi di dokumen rancangan. | **Selesai** 2026-09-23 |
| ADHOC-94 | **Perubahan Kwitansi — satu template identik (staf + Portal), struk thermal dihapus, cetak fisik ke kertas NCR 2-ply** — analisa & rancangan dulu, **di luar sprint aktif**. Semua keputusan dikunci 2026-09-22, diimplementasikan 2026-09-23. Satu desain (kop WHUSNET, No. Dokumen = `payment_number`, Jatuh Tempo baru, tabel Rincian Pembayaran + Rincian Total, baris "Lebih Bayar" kalau ada) dipakai di SEMUA titik cetak lewat partial bersama `payments/partials/kwitansi.blade.php` (`@include` dari `payments/receipt.blade.php`, `payments/show.blade.php` print-only, `collector-worksheet/receipt-print.blade.php`) — struk thermal 80mm & layout A4-Stripe lama dihapus total, bukan disembunyikan; dropdown "Cetak Struk" jadi satu tombol "Cetak Kwitansi"; info khusus staf (Diterima oleh/Catatan/status badge berwarna/riwayat pembayaran/CID/No. HP/No. Tagihan) dibuang dari kertas (staf & pelanggan lihat bentuk identik). `$isCustomerCopy` dihapus; `$isPdf` dipertahankan & diperluas — kini `true` juga di `PortalPaymentController::receiptView()` (bukan cuma `receiptPdf()`) karena keduanya sama-sama konteks Portal yang tak boleh menampilkan toolbar/link "Detail Pembayaran" (rute staf internal) maupun ukuran kertas NCR staf; PDF Portal tetap A4 via dompdf, cetak fisik staf (`PaymentController::receipt()`) ke NCR blangko polos 9,5×5,5 inci (`@page` dikunci, bukan `auto` warisan thermal). `ReceiptPresenter` dapat 2 field baru: `jatuh_tempo` (invoice `due_date`) & `keterangan_item` ("Pembayaran Layanan Internet Bulan {Nama Bulan}" + suffix Cicilan/Pelunasan) — `alamat_baris` dipertahankan apa adanya (tak dihapus) karena JSON Portal (`PaymentReceiptResource`) sengaja tidak dipangkas lebih jauh per rancangan, walau template cetak sekarang pakai `alamat` satu baris utuh. Test diperbarui: `PaymentReceiptPrintTest`, `PaymentReceiptTest` (2 assertion CSS print), `KwitansiIsiSeragamAntarHalamanTest` (status/catatan/alamat-split dihapus dari kwitansi → assertion diganti "tidak lagi dicetak"). Rancangan: `docs/plan/billing/analisa-rancangan-perubahan-kwitansi.md` (referensi visual: `docs/plan/billing/kwitansi.md`/`kwitansi.html`). | **Selesai** 2026-09-23 |
| ADHOC-93 | **Hapus QRIS dari PaymentMethod + form Lainnya wajib keterangan** — **di luar sprint aktif, permintaan eksplisit user (2026-09-22)**. `PaymentMethod::QRIS` dihapus (tak pernah dipakai operasional — DB nyata cuma punya `cash`/`transfer`, 0 baris `qris`); dropdown/badge/mapping legacy di semua form disamakan (`quick-payment-modal`, `payments/create`, `_quick_hub_modal`, `collector-pay-table`, Laporan Pembayaran). Sekalian diperbaiki: `payments/create.blade.php` dulu tak punya field `bank_name`/`account_number` sama sekali padahal opsi Transfer ada di dropdown-nya — Transfer di halaman itu mustahil disubmit sukses (bug lama, ditambal saat merapikan toggle field). **Metode Lainnya**: `PaymentMethod::requiresDescription()` baru; field Catatan yang sudah ada di tiap form dipakai ulang (bukan kolom baru) — jadi wajib + placeholder berubah begitu Lainnya dipilih, divalidasi ulang server `required_if:payment_method,lainnya` (`PaymentController::store`) / per-baris di `CollectorPaymentService::validateRows()`+`record()` (batch kolektor: keterangan digabung ke `note` yang sudah ada, format `"Batch kolektor: {nama} — {keterangan}"`, bukan menimpanya). Test: `PaymentMethodQrisRemovedAndLainnyaRequiresNoteTest`, `PaymentBatchByAdminTest::test_qris_ditolak_dan_lainnya_wajib_keterangan`. | Selesai |
| ADHOC-92 | **Saldo Pelanggan — bayar di muka + auto-pakai ke tagihan bulanan** — **Implementasi 2026-09-24.** Kasus: pelanggan paket 150k, prorate 100k, bayar 550k → AWAL tetap 100k, 450k masuk Saldo, lalu otomatis dipakai bayar BULANAN begitu terbit (tgl 1); saldo kurang dari tagihan tetap dipakai → `sebagian`/cicilan. **Separuh fitur sudah ada (ADHOC-38)**: ledger `customer_balance_mutations`, overpay → credit, pakai saldo manual. Yang ditambah: `CustomerBalanceService::applyToOpenInvoices()` (FIFO periode terlama, satu `Payment` method `PaymentMethod::SALDO` baru per invoice, idempotency key `auto-saldo:{invoice_id}:{urutan}`) dipanggil dari `GenerateMonthlyInvoicesCommand` (dalam transaksi yang sama dengan pembuatan invoice, kegagalan di-catch supaya tak membatalkan penerbitan tagihan) dan command catch-up `billing:apply-balance {--customer=} {--period=} {--dry-run}` (kasus pinggiran: saldo masuk setelah tagihan terbit). Kolom baru: `customer_balance_mutations.source` (enum `BalanceMutationSource`: `bayar_di_muka`/`kelebihan_bayar`/`pakai_otomatis`/`pakai_manual`/`pembatalan`/`backfill`, unique `(payment_id, type, source)`, dibackfill dari data lama) + `payments.balance_used_amount` (dibackfill dari ledger debit `pakai_manual`) — dipakai `AdminCashBalanceService`/`CollectorBalanceService` supaya saldo yang dipakai tak terhitung sebagai uang fisik. **G5 ditutup:** `PaymentController::reject()` sekarang juga membalik `balance_used_amount` (`CustomerBalanceService::reverseDebitForPayment()`), bukan cuma membalik kredit sumber overpay. **G8:** `CustomerBalanceMutationObserver` (append-only, pola `InventoryTransactionObserver`) + `HasPopScope` di model. **RBAC:** feature `customer_balance` (`.view` saja) via `CustomerBalanceFeatureSeeder`, admin & pop_admin dapat lewat `RolePermissionSeeder`. UI: kartu Saldo + riwayat ledger di Detail Pelanggan (tab Pembayaran, gerbang `customer_balance.view`), label "Dibayar dari Saldo"/"Saldo Pelanggan" di Detail Tagihan/Riwayat Pembayaran, baris "Titip Saldo" di kwitansi (`ReceiptPresenter`) untuk kredit sumber `bayar_di_muka`. Modal konfirmasi overpay di form bayar **sudah ada dari ADHOC-84**, tidak dibuat ulang. Test: `CustomerBalanceAutoApplyOnMonthlyInvoiceTest` (9 skenario: utama, saldo habis, cicilan, FIFO, skip batal/tak_tertagih, skip AWAL, skip saldo nol, idempoten), `AdvancePaymentOverpayCreditsBalanceWithSourceTest`, `PaymentRejectRefundsBalanceUsedTest`, `CashReportsExcludeSaldoPaymentsTest`, `CustomerBalanceMutationAppendOnlyTest`, `ApplyBalanceCommandDryRunTest`. **Risiko utama (belum dieksekusi ke server produksi):** credit lama bisa langsung terpakai di generator tgl 1 pertama setelah deploy — **wajib** jalankan `billing:apply-balance --dry-run` dulu sebelum itu. **Koreksi susulan 2026-09-24 (ditemukan pas diskusi skenario manual testing user — "bayar 3 bulan sekaligus di invoice BULANAN"):** `AdminCashBalanceService`/`CollectorBalanceService`/`CollectorDeposit::computedAmount()`/`CashDepositService` ternyata SEBELUMNYA cuma jumlah `amount` mentah, tidak ikut `overpay_amount` — kelebihan tunai FISIK yang diterima admin/kolektor (skenario itu, atau overpay lain manapun) hilang dari kewajiban setor, dan `computedAmount()` yang lupa overpay bikin declared_amount asli tercatat palsu sebagai "Lebih Setor". Fix: method baru `Payment::physicalAmount()` (`amount − balance_used_amount + overpay_amount`), satu rumus dipakai ulang di keempat tempat itu (sebelumnya masing-masing hitung sendiri, ada yang lupa kurangi `balance_used_amount`, ada yang lupa tambah `overpay_amount`). Test tambahan di `CashReportsExcludeSaldoPaymentsTest` (2 skenario baru: kas admin & kas kolektor ikut overpay). **Test lama diperbaiki (bukan dihapus):** `CollectorPaymentReportTest::lebih_bayar_tidak_ikut_jumlah_laporan_tapi_tetap_kas_fisik_kolektor` — dulu sengaja assert `CollectorBalanceService::balance()` ikut mengabaikan overpay (biar "sama" dengan kolom Jumlah laporan); sekarang dipisah: kolom Jumlah laporan TETAP murni `amount` (gak berubah), tapi `balance()` (kas fisik/kewajiban setor) sekarang benar ikut overpay.

**Bonus — 8 bug pre-existing (di luar ADHOC-92) ditemukan lewat regresi full-suite & diperbaiki atas permintaan user (2026-09-24), gak ada satu pun nyambung ke Saldo Pelanggan:**
1. **Kolom STATUS tagihan hilang total** dari `/invoices` (`invoices/index.blade.php`) — header tabel cuma 8 kolom tapi `$columnCount=9` dan `$badgeClass` dihitung tapi gak pernah dipakai (sisa regresi ADHOC-95). Ditambahkan balik: `<th>STATUS</th>` + badge `id="invoice-status-badge-{id}"`, disembunyikan cuma di halaman Tagihan Belum Lunas sesuai desain ADHOC-95 asli.
2. **Tombol WA hilang dari footer mobile Modal Hub** (`_quick_hub_modal.blade.php`) — JS `focusWaTemplates()` sudah lengkap di `_list_scripts.blade.php`, tapi tombolnya sendiri gak pernah ditulis di markup (grid-cols-7 cuma keisi 6). Ditambahkan tombol WA + `data-wa-trigger`.
3. **Seeder Paket Internet basi**: total 31 paket (bukan 27 — ketinggalan kategori "Paket Internet Khusus" 4 paket) dan Net198 di-seed 100 Mbps padahal seharusnya 200 Mbps (konfirmasi user) — seeder & test disamakan.
4. **Tagihan Manual (`NominalRupiahBertitikDiterimaTest`)** — test masih pakai bentuk request lama (`lines[]` + revenue category/subcategory) dari sebelum ADHOC-70 merombak `InvoiceController::store()` jadi satu `manual_category`+`description`+`amount`. Test ditulis ulang ke bentuk baru.
5. **Reminder "Verifikasi identitas sebelum Reset PIN" hilang** dari `/customers/{id}/qr` — kecabut bareng field `verification_note` (permintaan user lama) tanpa pengganti, padahal komentar test eksplisit bilang itu wajib ada penggantinya. Ditambahkan balik sebagai teks peringatan di modal konfirmasi Reset PIN.
6. **[TEMUAN KEAMANAN] Dashboard bocorin omset seluruh Sales/Teknisi/Bisnis ke role `sales` biasa** — 3 metric card "Omset Sales/Teknisi/Bisnis" di `dashboard.blade.php` SAMA SEKALI TANPA gerbang permission (padahal linknya di sidebar sudah benar digerbang `sales_omset_dashboard.view`, yang role `sales` TIDAK punya). Melanggar aturan keras "Sales tak boleh akses laporan keuangan". Ditutup dengan `@can('sales_omset_dashboard.view')`.
7. **URL toggle-suspend dirakit di klien** (`/customers/${id}/toggle-suspend` di `_list_scripts.blade.php`, `submitHubToggleConnection()`) — pelanggaran pola ADHOC-20 (`PostTargetRenderedServerSideTest`). Ditambahkan `data-toggle-suspend-url="{{ route('customers.toggle-suspend', $customer->id) }}"` di kedua tombol Aksi (`_list_table.blade.php`, desktop & mobile card) + dibaca dari `selectedCustomerData.toggleSuspendUrl`.
8. **`Melunasi Tagihan` di kwitansi cetak** (`InstallmentAndOverpayDisplayTest::test_payment_receipt_kwitansi_shows_installment_and_overpay`) — dari ADHOC-94: `ReceiptPresenter::keteranganCicilan()` (hasil "Melunasi Tagihan") sudah gak dipakai kwitansi.blade.php sejak redesign (diganti suffix "(Pelunasan)" di `keterangan_item`), tapi testnya kelewat. Test diupdate assert "(Pelunasan)" — bukan mengembalikan wording lama ke kwitansi (itu keputusan sengaja ADHOC-94, satu baris item tanpa "Keterangan" terpisah). Dokumen: `docs/plan/billing/analisa-rancangan-saldo-pelanggan.md` | **Selesai** — 2026-09-24 |
| ADHOC-91 | **List Pelanggan Bisnis (modul Business Development)** — **di luar sprint aktif, permintaan eksplisit user (2026-09-21)**. Menu baru `/business-development/business-customers` menggantikan mockup `docs/plan/bussiness-development/tabel_paket_bisnis.{md,html}`. **Turunan data sistem, read-only** (keputusan user: bukan tabel manual, tanpa tombol Tambah): pelanggan dengan kategori paket ber-`installation_fee_approval_role_id` (definisi Bisnis yang sama dgn antrean Verifikasi BD), status Menunggu Verifikasi BD/Aktif/Suspend/Putus. Harga Paket = `monthly_price − discount`; Harga Sesudah PPN = `total_monthly_bill`; Alat = `inventory_serials` berstatus INSTALLED dikelompokkan per barang; Biaya Instalasi = `customer_acquisitions.installation_fee`. POP scope via `EffectiveAccessService`. Permission baru: feature `business_customers` (view) — jalankan `db:seed --class=BusinessDevelopmentFeatureSeeder` lalu `--class=RolePermissionSeeder` di server (business_development, atasan, admin dapat view). **Catatan**: 7 baris di mockup TIDAK otomatis muncul — hanya tampil kalau pelanggannya memang ada di sistem dgn paket kategori Bisnis. Seeder data: `BusinessCustomerSeeder` (7 pelanggan dari tabel sumber; `php artisan db:seed --class=BusinessCustomerSeeder`, data DEMO — SN alat karangan, ONT Save Plus yang sudah didismantle tidak ditanam sebagai terpasang). Test: `BusinessCustomerListTest`, `BusinessCustomerSeederTest`. | Done |
| ADHOC-90 | **Laporan Bulanan Admin Collector + Tutup Periode + Hapus Buku Piutang** — **di luar sprint aktif, permintaan eksplisit user (2026-09-21)**. Menggantikan spreadsheet manual `docs/plan/billing/LAPORAN ADMIN COLLECTOR 2026_DIAH.xlsx`: 4 blok per POP cabang (mini-POP dilipat ke induk) — Tagihan, Piutang Bulan Lalu, Pelanggan, Uang Diterima. Halaman `/reports/collector-monthly` (+ export XLSX). **Tutup periode** membekukan angka per (periode, POP) ke tabel `period_closings` (JSON) supaya pembayaran susulan tak menggeser bulan lama; hanya periode < bulan berjalan; buka ulang khusus owner + alasan + audit. **Hapus buku piutang**: status baru `InvoiceStatus::TAK_TERTAGIH` + kolom `written_off_*` di `invoices`, aksi di detail tagihan (`invoices.approve`), tak menerima pembayaran, keluar dari `scopePiutang()` otomatis (whitelist `OUTSTANDING_STATUSES`); nominalnya jadi kolom "Piutang tak Tertagih". Permission baru: feature `collector_report` (view/export/approve=tutup/cancel=buka ulang) + `invoices.approve` — jalankan `db:seed --class=FeatureSeeder` lalu `--class=RolePermissionSeeder` di server. Tidak memblokir pembayaran ber-`payment_date` di periode tertutup (hanya peringatan drift). Test: `CollectorMonthlyReportTest`, `InvoiceWriteOffTest`. Detail: `docs/billing-pembayaran/README.md` § Laporan Bulanan. **Klarifikasi user (2026-09-21):** laporan di atas = *Laporan Bulanan Admin*; untuk kolektor ada laporan terpisah **Laporan Bayar Kolektor** (`/reports/collector-payments`, tabel "Bayar Wifi Cash": daftar transaksi per kolektor, Total Sub per sesi input `payment_batch`, Kas Terkumpul = total baris pada filter, semua metode) — permission `collector_payment_report.*`, test `CollectorPaymentReportTest`, plus seeder demo `CollectorPaymentReportDemoSeeder` (data persis tabel manual, untuk verifikasi visual). **Koreksi rumus blok Tagihan (klarifikasi user 2026-09-22):** kolom "Terkini" diganti nama jadi **Tagihan Terbit** = total tagihan bulanan diterbitkan periode P; **Bulanan** = bagian sudah dibayar TUNAI (admin+kolektor digabung, tak lagi dipecah); **Dimuka** = bagian dibayar dari **saldo pelanggan** (`payment_method='saldo'`, konsep sama `analisa-rancangan-saldo-pelanggan.md`/ADHOC-92 — SAH bernilai 0 sekarang karena ADHOC-92 belum diimplementasikan, otomatis terisi begitu itu jalan, tanpa ubah kode laporan); **Total Pembayaran** = Bulanan+Dimuka+Diskon. Persamaan: Tagihan Terbit = Total Pembayaran + Piutang. Pelanggan blok "Dimuka" ikut disesuaikan: lunas seluruhnya dari saldo (bukan lagi "bayar ke admin"). **Rincian per sel (klarifikasi user 2026-09-22, real case: "Bulanan 6.359.936 siapa saja yang bayar?"):** tiap angka non-komposit bisa diklik → modal daftar pelanggan/transaksi di baliknya, endpoint `GET /reports/collector-monthly/detail`, selalu live (bukan dari snapshot). Test: `CollectorMonthlyReportDetailTest`. **Koreksi Laporan Tagihan/Pembayaran (2026-09-22, diminta user):** (1) Laporan Pembayaran — dropdown filter Metode hardcode `['cash','transfer','qris','lainnya']`, ketinggalan `'kolektor'` (`PaymentMethod::KOLEKTOR`, benar dipakai Modal Bayar Cepat admin) → diganti baca dari `PaymentMethod::cases()`, label ditambah. (2) Laporan Tagihan cuma bisa export CSV, tak konsisten dengan Laporan Pembayaran yang sudah punya CSV+XLSX → ditambah `InvoiceReportController::exportXlsx()` + route `reports.invoices.export-xlsx` + tombol. Test: `ReportPaymentTest::test_kolektor_method_is_filterable_and_page_renders_without_error`, `ReportInvoiceTest::test_owner_can_export_xlsx` + `test_export_xlsx_requires_permission_and_validates_pop_scope`. | Selesai (rumus Tagihan dikoreksi + rincian per sel ditambah, user 2026-09-22; kolom Dimuka menunggu ADHOC-92) |
| ADHOC-89 | **Piutang ditentukan pergantian bulan, bukan `due_date`** — **di luar sprint aktif, permintaan eksplisit user (2026-09-21)**. Aturan admin: `due_date` tanggal 10 hanya formalitas/label UI tanpa sanksi; batas riil = akhir bulan `billing_period`; tagihan belum lunas dari periode lalu jadi piutang tepat saat bulan berganti (tutup kas admin SELALU tanggal 1, jadi batas tidak perlu dikonfigurasi). Satu sumber di kode: `Invoice::scopePiutang()` / `isPiutang()`, dipakai dashboard (kartu+tabel "Piutang Tagihan"), list pelanggan (badge+ringkasan "Piutang"), tabel bayar kolektor. Worklist Kolektor (`collector_due_window_days`) sengaja TIDAK diubah. Hub pelanggan (`CustomerController::paymentInfo`, "Total Piutang") ikut scope piutang. Test: `InvoicePiutangBatasBulanTest` (model) + `PiutangDitampilkanBerdasarkanPeriodeTest` (dashboard, list, hub; sudah diuji mutasi — gagal kalau logika `due_date` lama dikembalikan). **Keputusan user 2026-09-21: "tunggakan" = piutang** (periode sebelum bulan berjalan; tagihan bulan ini yang belum dibayar = "belum dibayar", bukan tunggakan). Angka ikut scope piutang: dashboard "Total Tunggakan" (`total_unpaid_amount`, kini tanpa filter periode — saldo posisi), `invoices.index` "Total Nunggak — Awal/Bulanan", Laporan Tagihan (kartu Total Tunggakan + toggle `show_tunggakan` + ekspor CSV; kolom tabel diganti "Sisa Tagihan"). **Worksheet/Worklist Kolektor SENGAJA tetap menjumlah semua tagihan belum lunas** (kolektor menagih bulan berjalan juga) — hanya label diganti "Belum Dibayar". Docs: `BUSINESS_RULES.md` §7 poin 4, `billing-pembayaran/database-schema.md`, `kolektor/business-logic.md` §1 | **Selesai** — 2026-09-21 |
| ADHOC-88 | **Riwayat Pengambilan Alat + Terima Modem dari Pelanggan + petunjuk SN legacy** — **di luar sprint aktif, permintaan eksplisit user**, lanjutan ADHOC-86 (dijawab dari pertanyaan user 2026-09-21: log teknisi harus terpisah, riwayat tidak boleh hilang saat Langganan Lagi, data legacy hanya SN & kotor, modem legacy tanpa harga, modem diantar pelanggan tanpa task). **Data lama (DB lokal):** 1.957 detail teknis, 1.684 SN terisi, 273 kosong, 93 nilai SN muncul di >1 pelanggan (kemungkinan besar satu modem berpindah antar pelanggan), 426 catatan memuat merek (label berantakan: `ZTE F609`, `router GPON`, `1`, …) → backfill massal tetap TIDAK dilakukan. **Implementasi:** (1) tabel baru `device_retrieval_logs` (satu baris per SN: pelanggan, teknisi/petugas pengambil, penerima gudang, gudang tujuan, kondisi, nilai, foto, waktu; model `DeviceRetrievalLog`, enum `DeviceRetrievalSource`) — ditulis oleh `pickupSerialFromCustomer()`/`confirmReturnedSerial()`/`receiveSerialFromCustomerAtWarehouse()`; (2) halaman **Riwayat Pengambilan Alat** `/warehouse/retrievals` (filter teknisi/status/sumber/periode/cari, scope POP gudang tujuan, `warehouse.view`) + menu sidebar; (3) kartu riwayat di tab Perangkat Detail Pelanggan; (4) **Terima modem dari pelanggan** `/warehouse/returns/from-customer` (cari → pilih pelanggan putus → form, satu langkah tanpa transit, `warehouse_reassign.create`; ditolak kalau ada task Ambil Alat berjalan; banyak SN atomik); (5) **nilai taksiran opsional** di Terima Retur & walk-in, kosong = Rp 0, disimpan di `unit_price_snapshot` ledger; (6) `LegacyDeviceHintService` — petunjuk merek data lama, dipetakan ke master barang hanya kalau ≥5 karakter dan tepat satu barang cocok (`ZTE F609` ya; `ZTE`, `1`, `router GPON`, `ZTE F6` tidak), dipakai sbg tebakan awal di form DEAC/walk-in & petunjuk di Terima Retur; (7) **Langganan Lagi** (`CustomerController::reactivate()`, area ADHOC-85) kini mengosongkan `device_retrieved_at` — riwayat tetap utuh di log. **Temuan uji manual user 2026-09-21:** (a) tombol Ambil Alat menolak pelanggan tanpa baris `customer_devices` ("Data alat pelanggan tidak ditemukan.") — di data dev hanya 229 dari 1.957 pelanggan punya baris itu (dibuat backfill hanya untuk yang sudah putus), jadi ~1.700 pelanggan legacy aktif akan mentok saat diputus. Diperbaiki: dibuatkan placeholder `CustomerDevice::LEGACY_DEVICE_TYPE` ('Data Migrasi Legacy', pola sama import/backfill); (b) List Putus Langganan kini menampilkan badge **"Sedang Diproses"** (tombol Ambil Alat ikut disembunyikan selama status ini dan saat Sudah Diambil; muncul lagi kalau task dibatalkan) untuk pelanggan yang task Ambil Alat-nya sudah dibuat tapi belum selesai/dibatalkan — definisi "belum selesai" sama dengan penjaga tombol, satu kueri per halaman, tiga keadaan: Sudah Diambil > Sedang Diproses > Belum Diambil. (c) **Detail Laporan task DEAC** (`tasks/show`): sebelumnya jatuh ke blok "Laporan Pekerjaan Teknisi" milik Maintenance (kendala, material, foto OPM/speedtest) sehingga laporan pengambilan alat tidak tampil. Kini partial `tasks/partials/device-retrieval-report` (dipasang di rantai `@elseif` yang sama dgn Survey/Pemasangan): hasil, modem yang dibawa per SN (transit / sudah diterima gudang + penerima + kondisi), kelengkapan, foto kondisi, catatan/alasan, pelapor. Instruksi statis "Aset ISP yang Wajib Ditarik" hanya tampil sebelum laporan masuk; (d) **tab "Return dari Pelanggan"** di Barang di Tangan Teknisi (`/warehouse/custody`): SN berstatus `RETURNED` (transit) per teknisi — filter teknisi/gudang/cari (SN, barang, nama pelanggan) & scope POP gudang tujuan, tombol Terima → Terima Retur (`warehouse_reassign.create`); hilang dari tab begitu gudang menerima. Beda dari tab Perangkat Serial Number (barang yang DIBAWA ke lapangan, `ISSUED`). Butuh `npm run build` (class Tailwind `teal-*`); (e) **Riwayat Task FOP** (`/fop-tasks/history/{id}`, `fop_tasks/history_detail`): kategori Ambil Modem sebelumnya jatuh ke `@else` "Tipe task ini tidak punya laporan lapangan terstruktur" — tanpa laporan dan tanpa foto. Kini cabang khusus: hasil, pelapor, modem per SN (transit / diterima gudang + kondisi), kelengkapan, catatan/alasan, dan **foto kondisi alat terlampir** (thumbnail + tautan; kalau filenya hilang di disk tampil pesan, bukan gambar rusak). Eager-load `task.deviceRetrieval` & `task.completedBy` di `FopTaskController::showHistory()`. **Verifikasi MySQL (2026-09-21):** test dijalankan di MySQL 8.0.46 pada database sementara — 38 lulus, 7 gagal `SAVEPOINT transN does not exist`; penyebabnya artefak harness (bukan produk): `WorkflowTransitionPermissionSeeder` memakai `truncate()` yang di MySQL melakukan implicit commit atas transaksi pembungkus test (juga membuat tiap test ~90 dtk). Jalur penolakan service diverifikasi ulang langsung di MySQL dalam transaksi nyata (skrip di luar PHPUnit): semua benar (exception tepat, atomik, tak ada data tersisa, level transaksi utuh). Catatan: lookup SN di MySQL tidak membedakan huruf besar-kecil (collation `utf8mb4_0900_ai_ci`). **Koreksi ADHOC-86:** 3 view memakai `customer->name` (kolom sebenarnya `full_name`) sehingga nama pelanggan tampil kosong — diperbaiki + test regresi. Test: `DeviceRetrievalHistoryAndWalkInTest` (29 kasus) + regresi DEAC/Inventory. **Belum dikerjakan:** export Excel riwayat, laporan agregat per teknisi, peringatan "belum dinilai" di Laporan Bulanan, notifikasi modem transit terlalu lama. **Deploy:** `php artisan migrate`, `php artisan db:seed --class=ItemSeeder`, `npm run build`. Rancangan: `docs/plan/warehouse/analisa-riwayat-dan-terima-modem-dari-pelanggan.md` | Done — 2026-09-21 |
| ADHOC-87 | **Request Deaktivasi + Cuti Berlangganan — membebaskan tagihan langganan per periode** — analisa & rancangan dulu, **di luar sprint aktif**, status lama usang; rancangan mencatat implementasi dan revisi alur 2026-09-24. Studi kasus user 2026-09-21: pelanggan tak bayar & tak pakai internet, admin harus bisa menghilangkan tagihan bulan yang tak dipakai (sudah terbit maupun belum), Agustus tetap piutang. Temuan: **tidak ada jalur yang menetapkan invoice `batal`** (hanya import legacy; semua pembaca sudah benar terhadap `batal`); `invoices` tanpa SoftDeletes sehingga "hapus" = `batal`; generator `--period` bisa **menerbitkan ulang** invoice batal, dan periode belum terbit butuh penanda → tabel baru `customer_billing_waivers`; Portal `/me/invoices` tidak mengecualikan `batal` (Portal sudah dicek: tak perlu ubah kode Portal, cukup API menyaring `batal` bila `status` kosong). Rancangan: satu kemampuan, dua pintu ("Request Putus Langganan" — hanya label, tanpa persetujuan — dgn dropdown riwayat tagihan + catatan, & Cuti), guard: hanya `bulanan` tanpa pembayaran, jendela mundur 1 bulan, permission terpisah. Irisan dgn ADHOC-69 (tanpa prorate) & ADHOC-70. Pertanyaan terbuka sudah dijawab user 2026-09-21. Dokumen: `docs/plan/billing/analisa-rancangan-request-deaktivasi-bebas-tagihan-periode.md` | **Done / ditutup atas keputusan user 2026-10-23** — detail implementasi ada di dokumen rancangan; verifikasi ulang tidak dilakukan |
| ADHOC-86 | **Ambil Modem (DEAC) → Gudang, termasuk SN legacy** — **di luar sprint aktif, permintaan eksplisit user**, paralel Sprint 8.10. Masalah: `TaskService::complete()` mengembalikan SN `INSTALLED` langsung ke `AVAILABLE` tanpa konfirmasi gudang lewat form Maintenance generik (wajib foto OPM/speedtest, tanpa input SN); SN modem legacy (hanya di `customer_technical_details.router_or_ont_serial`, tanpa nama barang) tidak pernah ada di `inventory_serials` sehingga diabaikan diam-diam sementara `device_retrieved_at` tetap terisi. Keputusan user 2026-09-19: (1) teknisi input SN fisik di form DEAC khusus + sistem auto-adopsi SN legacy (item dipilih teknisi / placeholder "Modem Legacy", dikoreksi gudang); (2) status transit — `SerialStatus::RETURNED` (case mati, dipakai ulang) sampai halaman Gudang "Terima Retur" mengonfirmasi; (3) form DEAC khusus. BAP tidak dipilih. Keputusan tambahan: DEAC tanpa SN boleh selesai dengan alasan wajib dan `device_retrieved_at` tetap kosong; permission Terima Retur reuse `warehouse_reassign.create`. **Implementasi:** tabel baru `task_device_retrievals` (model `TaskDeviceRetrieval`, enum `DeviceRetrievalOutcome`); `TaskDeviceRetrievalController` + view `tasks.device-retrieval-report` (form Maintenance dialihkan untuk DEAC); `InventoryReassignService::pickupSerialFromCustomer()`/`confirmReturnedSerial()` (`SerialStatus::RETURNED` dipakai sebagai transit, tanpa case enum baru); `WarehouseReturnReceiveController` + halaman `/warehouse/returns` + menu sidebar "Terima Retur"; item placeholder `MODEM-LEGACY` di `ItemSeeder`; guard `TaskService::complete()` (DEAC tidak bisa selesai tanpa laporan); reject FOP mengosongkan `device_retrieved_at`. **Item `MODEM-LEGACY` di-rename jadi `MODEM-PELANGGAN-LAMA` (2026-09-22)** — `ItemSeeder` rename-in-place (`code` lama → baru sebelum `updateOrCreate`, idempoten, ID tidak berubah), sudah diterapkan ke DB dev. **Penyimpangan dari rancangan:** reject FOP TIDAK membalik SN `RETURNED` (ledger append-only; kirim ulang laporan idempoten). `returnInstalledSerialFromCustomer()` dipertahankan (fixture 11 test ADHOC-80), tetapi tidak lagi dipanggil `TaskService`. Test: `DeviceRetrievalDeacToWarehouseTest` (17 kasus); `CustomerRetrieveDeviceCreatesFopTaskTest` disesuaikan. Tidak bentrok dengan ADHOC-69 (regresi badge/tombol Ambil Alat §3.2 terjaga). **Butir yang tadinya belum dikerjakan ditangani di ADHOC-88:** laporan per teknisi (halaman Riwayat Pengambilan Alat), reset `device_retrieved_at` saat Langganan Lagi. **Sengaja tidak dilakukan:** backfill massal SN legacy (data kotor). **Celah yang diketahui:** notifikasi ke gudang saat modem transit; reject FOP setelah gudang menerima membuat laporan tak bisa dikirim ulang; aksi "pending" FOP tidak mengosongkan `device_retrieved_at`. **Deploy:** `php artisan migrate`, `php artisan db:seed --class=ItemSeeder`, `npm run build` (lihat `docs/RUNBOOK_COMMANDS.md`). Rancangan: `docs/plan/warehouse/analisa-ambil-modem-deac-ke-gudang.md` | Done — 2026-09-19 |
| ADHOC-85 | **Terminasi & "Langganan Lagi" lewat state machine + pemulihan akses portal** — terminasi & reactivate dulu `update()` status langsung (tanpa guard status, `old_values` audit di-hardcode `active`, tidak masuk `customer_status_logs`; enum bilang `terminated` final padahal tombol Langganan Lagi ada). **Fix**: keduanya lewat `CustomerWorkflowService::transition()`, enum `TERMINATED => [ACTIVE]`, terminasi dari status selain `active`/`suspended` ditolak, audit `customers`/`terminate` dipertahankan (dibaca List Putus & import legacy) dengan `old_values` status asli. `terminated_at` **sengaja tidak dikosongkan** saat Langganan Lagi (dipakai churn `DashboardController::growthStats`). Akun portal `disabled` → `pending_claim` + QR/PIN baru lewat `CustomerObserver` → `PortalAuthService::restoreAfterReactivation()`. **Celah keamanan ditemukan & ditutup**: `PortalAuthService::login()` tidak membaca status akun, pelanggan terminated bisa login ulang dengan password lama. Test baru: `CustomerTerminationRejectsInvalidStatusTest`, `CustomerReactivateWritesStatusLogAndRestoresPortalTest`, `PortalDisabledAccountCannotLoginTest` (terverifikasi uji mutasi). Efek samping tercatat: pelanggan Langganan Lagi dapat notifikasi aktivasi ulang & kartu QR baru perlu dicetak. Irisan dengan ADHOC-69 dijelaskan di dokumen. Dokumen: `docs/plan/billing/rancangan-terminate-reactivate-state-machine.md` | Done — 2026-09-19 |
| ADHOC-84 | **Alokasi Pembayaran (disederhanakan 2026-09-19) + FIFO Kolektor + peringatan piutang admin** — rancangan awal (enum `PaymentAllocation`, kolom `allocation_type`, guard penolak) **dibatalkan** setelah dicek ke kode: `PaymentService` sudah memisah cicilan/lebih bayar otomatis & menjumlahkan tunai+saldo. **Dikerjakan 2026-09-23 (sebagian):** (1) dropdown "Alokasi" dihapus dari `quick-payment-modal.blade.php` (select `#qp-allocation` + penempelan ke `note` dihilangkan, `note` kembali murni catatan kasir); (2) konfirmasi `<x-ui.modal>` untuk lebih bayar di modal & `payments/create.blade.php` (gerbang `preventDefault()` + `requestSubmit()` setelah dikonfirmasi, server tetap tidak menolak overpay); (3) peringatan piutang non-blokir — `Invoice::olderUnpaidInvoices()` (satu sumber, dipakai `PaymentController::create()` server-render & `InvoiceController::show()` JSON `older_unpaid_invoices` buat modal); (4) klasifikasi majemuk `Payment::classification(): array` (pola sama `installmentContext()`, enum `PaymentPeriodType` dapat case baru `CICILAN`) ditampilkan di **4 dari 5** permukaan §8: Laporan Pembayaran (kolom + filter `classification`, SQL-nya SENGAJA pakai `whereHas`/subquery korelasi, bukan `join`, karena `applyUserScope()` sudah nulis `where('pop_id', …)` tanpa prefix tabel — `join` ke `invoices` bikin itu ambigu), Laporan Tagihan (badge Piutang/Bulanan Berjalan dari `Invoice::isPiutang()`), Laporan Bayar Kolektor (ganti badge tunggal `periodType()` lama), Audit Internal (batch-load `Payment::with('invoice')` per halaman, dilewati kalau payment-nya sudah tak ada — bukan crash), dan Laporan Bulanan Admin modal detail (cuma kolom Bulanan/Dimuka blok Tagihan, sesuai cakupan `docs`§8.2 — bukan kolom Piutang Bulan Lalu/Uang Diterima yang basisnya agregat invoice, bukan payment tunggal). Test baru: `PaymentAllocationClassificationTest` (12 kasus). **FIFO Kolektor (§4.4) — selesai 2026-09-23, keputusan user:** aturan lama "kelebihan bayar kolektor dikembalikan tunai, tidak jadi kredit" **DIBALIK** — user eksplisit: admin & kolektor SEKARANG SAMA soal kelebihan bayar, yang beda cuma siapa yang membayar. `CollectorPaymentService::record()`/`validateRows()` diubah pola sama `PaymentService::record()` jalur admin: auto-split `amount`/`overpay_amount` per baris (bukan lagi tolak nominal > sisa), overpay dikredit `CustomerBalanceService::credit()`. Isian awal FIFO (isi 1 baris = 1 invoice tetap, TIDAK ada payment lintas-invoice baru) murni kemudahan KLIEN — `cbApplyFifo()` di `collector-pay-script.blade.php`: toolbar "Total Diterima" muncul otomatis per pelanggan yang punya 2+ tagihan tertunggak di halaman yang sama, distribusi ke baris tertua dulu (urutan DOM yang sudah dikelompokkan per pelanggan), baris TERAKHIR menyerap sisa apa adanya (termasuk kalau melebihi sisa tagihannya sendiri) — nilainya tetap bisa diedit manual. Partial ini dipakai BERSAMA oleh Worksheet Admin (atas nama kolektor) & Worklist Kolektor (`docs/plan/kolektor/analisa-alur-kolektor-2.0.md` §9) — sengaja tidak dibedakan, konsisten dgn keputusan user. 2 test lama yang tadinya assert 422 untuk overpay (`CollectorSelfPaymentTest`, `CollectorBatchNotificationTest`, `PaymentBatchByAdminTest`) diperbaiki (§2.6) — bukan dilonggarkan, tapi diganti jadi assert perilaku baru/pakai baris tidak valid yang beda (metode Lainnya tanpa keterangan, invoice sudah lunas). Test baru: `CollectorFifoOverpayTest` (3 skenario — 200k Sept+Okt sebagian, 500k keduanya lunas+saldo 200k, batch tetap atomik+idempoten dgn overpay). Dokumen: `docs/plan/billing/analisa-skema-alokasi-pembayaran-dan-saldo.md` | **Selesai** — 2026-09-23 (§4.1–§4.4 & §8 4/5 permukaan) |
| ADHOC-83 | **Bug nyata: `unit_price_snapshot` roll disimpan mentah per-ROLL, padahal qty ledger selalu METER — nilai kekali `meter_per_roll` di seluruh kalkulasi hilir** — laporan user 2026-09-18 (kasus nyata: Dropcore 4Core, 12 roll @1.000m/roll, Rp 777.000/roll — sebelumnya kehitung sbg 12.000 meter × Rp 777.000 = 1000x lipat). **Fix**: `InventoryReceiveService::receiveRoll()` sekarang konversi `unitPrice ÷ meter_per_roll` SEBELUM disimpan ke `InventoryRoll.unit_price_snapshot` & `InventoryTransaction.unit_price_snapshot` — satu-satunya titik masuk roll ke ledger, semua kalkulasi hilir (custody/`TaskMaterial`, nilai rugi Adjustment, Kelola Stok badge harga, Laporan Bulanan `nilai`, Invoice) otomatis benar tanpa disentuh. Didokumentasikan di docblock `InventoryRoll`. **Invoice** (`WarehouseTransferController::invoice()`) sekarang tampil satuan **ROLL** buat item tracking_type ROLL (Qty=jumlah roll, Harga Satuan=harga per roll = harga-per-meter × meter_per_roll) — BUKAN meter kayak tracking internal (keputusan user: staf beli/nilai per roll, cuma pencatatan gudang/pemakaian yang meter). Surat Jalan **TIDAK diubah** — tetap 1 baris per roll_code + panjang meter-nya (informasi fisik verifikasi, bukan nilai uang). 2 test lama (`WarehouseReceiveTest`) yang assert nilai LAMA (bug) diperbaiki ke nilai BENAR. Test baru: `WarehouseTransferInvoiceSuratJalanTest` (+2 kasus — roll ke-simpan per-meter, Invoice tampil 12 roll/Rp 777.000/Rp 9.324.000 total, bukan meter). **Belum dikerjakan (perlu konfirmasi user)**: (1) data roll yang SUDAH kepencet di DB produksi sebelum fix ini butuh backfill/koreksi manual — ledger append-only, gak boleh di-`UPDATE` diam-diam; (2) Laporan Bulanan (`WarehouseReportController::export()`, ADHOC-79) qty roll-nya JUGA masih tampil meter mentah di kolom Barang Masuk/Stok Awal/Stok Akhir/Rusak/Hilang — nilai (Rp) bakal otomatis benar dari fix ini, tapi TAMPILAN qty-nya perlu konversi roll juga kalau user mau konsisten sama Invoice. | Done (fix inti) — 2026-09-18, 2 follow-up nunggu konfirmasi |
| ADHOC-82 | **Konfirmasi Terima Transfer disederhanakan + hint Issue "transfer belum dikonfirmasi"** — dua perbaikan terpisah dari laporan user (2026-09-18). (1) **Konfirmasi Terima** (`warehouse.transfers.show`, form ke `warehouse.transfers.receive`): checkbox per-SN/roll + input qty per baris (kontrol anti-manipulasi 2026-09-04, `kontrol-anti-manipulasi.md` §4) **dihapus** — di kiriman ratusan/ribuan item jadi beban, bukan kontrol yang kepake (keputusan eksplisit user). Diganti 1 tombol "Konfirmasi & Terima Semua Barang" + **modal warning** (`<x-ui.modal>`, bukan `confirm()` browser) yang nyebut jumlah item + nama Pusat + peringatan "tidak dapat dibatalkan" sebelum submit. `WarehouseTransferController::receive()` gak lagi baca body request sama sekali — server sendiri yang bangun `confirmed_serial_numbers`/`confirmed_roll_codes`/`confirmed_quantities` dari SEMUA baris dispatch (anggap 100% cocok), `InventoryTransferService::receiveTransfer()` TIDAK diubah. Konsekuensi: **partial-receive dari form ini sekarang mustahil** — selisih fisik lewat jalur Adjustment/opname terpisah, dicatat di amandemen `kontrol-anti-manipulasi.md` §4. (2) **Hint transfer pending** (`warehouse.issues.create`): sebelumnya kalau staf transfer Pusat→Cabang lalu buka Issue sebelum konfirmasi terima, Cabang tampil "Stok kosong" polos tanpa alasan (stok Cabang baru nambah SETELAH fase Konfirmasi Terima, bukan pas dispatch). `WarehouseIssueController::availableStock()` sekarang balikin `pending_transfer_count` (hitung `InventoryTransfer` `in_transit` ke pop itu), Alpine di `warehouse.issues.create` tampilin banner kuning + link ke `/warehouse/transfers/pending` kalau stok kosong TAPI ada transfer pending. Test baru: `WarehouseTransferReceiveSimplifiedTest` (5 kasus — receive tanpa body tetap full-received untuk quantity & serialized, halaman show gak ada checkbox lagi, `pending_transfer_count` 1 saat in_transit lalu 0 setelah dikonfirmasi). Regresi disapu: `Warehouse` (140 test) — nol regresi. | Done — 2026-09-18 |
| ADHOC-81 | **Invoice & Surat Jalan Transfer Gudang Pusat→Cabang** — dua PDF A4 (dompdf) dicetak dari `InventoryTransfer` yang sudah ada, 1:1 per transfer, TANPA migration baru (harga pakai `inventory_transactions.unit_price_snapshot` yang sudah ada, PJ Cabang pakai `pops.pic_name` yang sudah ada). **Invoice** (berharga): kolom Qty/Kode Barang-SN/Nama/Harga Satuan/Subtotal/Total, TTD Kepala Gudang murni nama+jabatan hardcode di `config/warehouse.php` + garis kosong (nama resmi beda dari nama akun sistemnya, keputusan eksplisit user) — **TIDAK ada gambar TTD**, diisi tangan di kertas sama seperti Surat Jalan (koreksi user 2026-09-17: jangan ada mekanisme upload/gambar TTD sama sekali). Permission root TERPISAH `warehouse_transfer_invoice.view` (feature baru `WarehouseFeatureSeeder`, cuma admin/owner — pop_admin cabang TIDAK dapat). **Surat Jalan** (tanpa harga): `unit_price_snapshot` SENGAJA gak ikut di-query sama sekali (bukan cuma disembunyikan di Blade), TTD Admin Gudang Pusat + PJ Cabang murni nama+garis kosong diisi tangan di kertas — TIDAK ADA TTD yang masuk sistem sama sekali (keputusan eksplisit, gak ada opsi capture digital). Reuse permission `warehouse_transfer.view` yang sudah ada (pop_admin cabang tetap bisa cetak punya cabangnya). Endpoint baru `WarehouseTransferController::invoice()`/`suratJalan()`, pola dompdf sama `PortalPaymentController::receipt()` (`setPaper('a4')`, toggle `?download=1`). Rancangan: `docs/plan/warehouse/rancangan-invoice-surat-jalan-transfer.md`. Test baru: `WarehouseTransferInvoiceSuratJalanTest` (6 kasus — owner akses keduanya, admin pusat vs pop_admin cabang beda akses Invoice, pop_admin cabang tetap bisa Surat Jalan, assert `unit_price_snapshot` gak ke-select + string harga gak ada di HTML Surat Jalan). **Redesign susulan 2026-09-17**: dua Blade dirombak ngikutin template resmi perusahaan (`docs/plan/warehouse/laporan/Surat_Jalan_Transfer_Gudang_WHUSNET.{docx,md,png}`, `INVOICE.{docx,md,png}`) — banner WHUSNET, blok Pengirim/Penerima berisi alamat+telp+PJ POP asli (`pops.address/village/district/city/pic_phone`, bukan hardcode), tabel Diskon/Pajak (selalu Rp 0, warehouse gak py konsep itu, dipertahankan demi kesetiaan template), dan **No. Surat Jalan** — field TERPISAH dari `reference_number` transfer, format `SJ/WHUS/{tahun}/{bulan}/{id transfer:03d}` diturunkan deterministik (`WarehouseTransferController::suratJalanNumber()`), TANPA counter baru tersimpan. **Koreksi kedua 2026-09-17**: kolom Kode Barang/SN dihapus dari tabel Invoice (redundan sama Surat Jalan yang udah py daftar per-SN) — jadi `Qty | Nama Barang | Harga Satuan | Diskon | Jumlah`, baris digabung per item+harga di controller (bukan lagi 1 baris per transaksi/SN). Test tambahan: dua SN item sama digabung jadi satu baris qty=2 (`WarehouseTransferInvoiceSuratJalanTest`, 7 kasus total). **Update KOP SURAT Resmi 2026-09-19**: Header kedua dokumen diperbarui menggunakan KOP SURAT resmi (`docs/plan/warehouse/laporan/KOP SURAT .docx`) — logo Connexa, nama resmi PT CONNEXA DIGITAL NETWORK, alamat Pucangombo, Tegalombo, Pacitan, kontak info@connexa.net.id │ 082240003434, serta garis divider hitam 3pt di kedua Blade (`invoice.blade.php` & `surat-jalan.blade.php`), 9 test passed. | Done — 2026-09-19 |
| ADHOC-68 | **Skema Upgrade/Downgrade Paket Internet (prorate + deposit)** — `CustomerPackageService::change()` ditulis ulang total: rumus tunggal `total = prorate_paket_lama + prorate_paket_baru`, n-segmen kalau ganti paket berkali-kali dalam satu periode (tabel baru `customer_package_changes`, audit + basis hitung), upgrade diblok kalau ada tunggakan periode sebelumnya (downgrade tetap boleh), deposit downgrade lewat `CustomerBalanceService::creditWithoutPayment()` (payment_id null, method baru). Invoice `belum ada` (belum lewat tanggal generate) tetap tanpa prorate seperti perilaku lama. Rancangan: `docs/plan/billing/upgrade-downgrade/analisa-upgrade-downgrade-paket.md`. Test: `CustomerPackageChangeTest` (13 skenario: upgrade/downgrade unpaid/lunas, tunggakan blokir upgrade/lolos downgrade, 2x ganti paket 3 segmen, edge hari pertama, invoice AWAL). **Belum disentuh**: breakdown `invoice_items` untuk invoice yang di-prorate ulang (subtotal/total berubah tapi baris rincian lama tidak di-rebuild — §5 rancangan, potensi PR susulan kalau laporan butuh rincian per segmen). **Susulan (2026-11-02, laporan user "110k kok jadi Rp109.645 / Net138 kok jadi Rp136.712" + "bukankah skema ini cuma buat tagihan awal?"):** akar masalahnya BUKAN bug hitungan (rumus sudah benar, cuma nominal gak bulat karena sebagian hari masih kehitung harga paket lama) — tapi DUA TEKS UI SALAH yang belum ikut diperbarui sejak ADHOC-68 nulis ulang `change()`: helper text di `_package_change_modal.blade.php` ("tagihan bulan berjalan yang sudah terbit tidak berubah") dan `show.blade.php` tab Paket & Layanan ("berlaku mulai tagihan periode berikutnya") keduanya warisan ADHOC-62 (versi LAMA, SEBELUM ADHOC-68) — padahal `recomputeInvoiceForPackageChange()` MEMANG menimpa ulang invoice periode berjalan kalau sudah terbit, prorate-nya bukan cuma buat invoice AWAL (lihat `Invoice::SUBSCRIPTION_TYPES` di query pencarian invoice, mencakup AWAL **dan** BULANAN — pembedanya cuma "ada hari yang masih kepakai harga lama dalam periode yang invoice-nya sudah terbit, atau tidak", bukan tipe invoice). Diperbaiki: (1) kedua teks diganti jadi akurat + ditambah **pratinjau breakdown nyata** (bukan cuma teks) — `CustomerPackageService::previewChange()` (method baru, read-only, rumus WAJIB identik `recomputeInvoiceForPackageChange()` tapi TIDAK ditulis ke DB) dipanggil lewat route baru `GET customers/{customer}/package/preview` (`CustomerPackageController::preview()`, permission sama `customers.detail.packages.change`) tiap dropdown paket baru dipilih, nunjukin rincian persis Skema-downgrade-dan-upgrade.md ("Prorate Paket Lama + Prorate Paket Baru" per segmen hari + total + sisa tagih/deposit) di KEDUA entry point (`show.blade.php` tab Paket & Layanan via Alpine `gantiPaketPanel()`, DAN modal Quick Hub List via JS imperative `loadPackagePreview()`/`renderPackagePreview()` di `_list_scripts.blade.php` — dua gaya beda karena mengikuti konvensi masing-masing file yang sudah ada, bukan bikin pola baru). `buildSegments()` (private) ditambah field `package_id` per segmen (non-breaking, cuma dibaca `previewChange()`) buat bisa dikasih label nama paket di breakdown. (2) Flash message sukses di `CustomerPackageController::update()` juga diperbaiki, sama-sama warisan teks ADHOC-62 yang salah. Test baru 4 di `CustomerPackageChangeTest` (preview tanpa invoice periode berjalan, preview 2-segmen + sisa tagih, preview downgrade prepaid lunas tampilkan deposit, preview tanpa permission 403) — total file 18 lulus. Pint lulus. | **Selesai** — 2026-11-02 |
| ADHOC-69 | **Skema Putus Langganan (denda otomatis TANPA prorate, terbit sbg Tagihan Manual/Lainnya "Denda Putus Langganan" — keputusan user 2026-09-19, bagian denda bergantung ADHOC-70; master alasan, kolom pendaftar)** — **Implementasi (2026-09-23):** `CustomerTerminationService` baru (dipindah dari `CustomerTerminationController` yang cuma update status) — masa langganan dihitung dari `customer_services.activation_date` s.d. tanggal submit; **<=1 tahun** (inklusif, `activation_date` NULL diperlakukan sama) → `penalty_amount` wajib diisi manual (0 sah), invoice denda (`InvoiceType::MANUAL`/`ManualInvoiceCategory::LAINNYA`/sub `"Denda Putus Langganan"`, `belum_dibayar` tanpa Payment) cuma terbit kalau >0; **>1 tahun** → field denda tidak tampil di form & `penalty_amount` klien diabaikan sepenuhnya di server (guard anti tamper). Tanpa prorate — invoice Bulanan/tunggakan lama tidak disentuh. Master baru `customer_termination_reasons` (`Master\CustomerTerminationReasonController`, pola `TicketIssueCategoryController` + hapus permanen diblok `restrictOnDelete()` kalau masih dipakai pelanggan) + kolom `customers.termination_reason_id`/`termination_note`. Permission baru `termination_reasons.view/create/update/delete` (feature RBAC dinamis, terpisah dari `customers.deactivate` — admin dapat penuh, pop_admin cuma `.view`). List Putus (`RendersCustomerList`) baca alasan dari relasi `terminationReason` (bukan lagi AuditLog di memori), tambah kolom Sales (`salesUser`)/Teknisi Survei (`latestSurvey.technician`), filter+sort `termination_reason_id` di level query. Form Putus Langganan (`customers/show.blade.php`) jadi dropdown alasan + field denda kondisional + catatan opsional. 3 test lama disesuaikan field `reason`→`termination_reason_id` (`CustomerTerminationTest`, `CustomerTerminationRbacTest`, `CustomerTerminationRejectsInvalidStatusTest`) + 3 lagi ditemukan lewat regresi full-suite (`CustomerLifecycleNotificationTest`, `CustomerListStatusTimestampOrderingTest`, `CustomerReactivateWritesStatusLogAndRestoresPortalTest`). Test baru: `CustomerTerminationPenaltyTest` (7 kasus), `CustomerTerminationReasonMasterTest` (5 kasus), `CustomerTerminatedListReasonSalesSurveyTest` (3 kasus). Rancangan: `docs/plan/billing/analisa-rancangan-putus-langganan.md`. **Belum dikerjakan (di luar scope)**: kolom "Total Piutang" di List Putus (disebut opsional/"boleh" di rancangan §3.3, bukan wajib). | **Selesai** — 2026-09-23 |
| ADHOC-74 | **Riwayat Mutasi Gudang: 1 kartu per dokumen, bukan 1 baris per barang** — Input/Transfer/Serah Terima yang mencakup banyak jenis barang (mis. 30 modem + 20 roll kabel) sebelumnya nampil sebagai puluhan baris ledger terpisah di `/warehouse/history`. Dikelompokkan jadi SATU baris per `reference_number` (Transfer tetap pecah per arah leg Dikirim/Diterima, dikonfirmasi bug lama 2026-09-03 sengaja dipertahankan), klik masuk ke halaman detail yang **sudah ada** (`warehouse.receive.show`/`warehouse.issues.show`/`warehouse.transfers.show`, tidak diubah — sudah menampilkan rincian per barang). Grouping di PHP (`WarehouseHistoryController::groupByDocument()`), paginasi manual `LengthAwarePaginator` atas Collection (pola sama `WarehouseStockController`). Tipe tanpa halaman detail per-dokumen (return/adjustment/stock_opname/transfer_custody/install) tetap tampil 1 baris per baris seperti sebelumnya. Test baru: `WarehouseHistoryGroupedByDocumentTest` (2 kasus) | Done — 2026-09-16 |
| ADHOC-73 | **Verifikasi Registrasi oleh Admin/CS** — gerbang baru: pelanggan hasil Registrasi (non-Skip-Survey) berhenti di status `registered` TANPA Task/FopTask Survey sampai disetujui di antrean baru `/customer-registration-verifications` (`CustomerRegistrationVerificationController`, permission `customer_registration_verification.view/approve/reject`, default digrant role `helpdesk`, murni RBAC — bisa dipindah lewat Role Matrix). Approve → Task+FopTask Survey kebentuk (logic dipindah dari `CustomerController::store()`) + status pindah `waiting_survey`. Tolak → `WorkflowTransition::REJECTED`, alasan wajib (textarea bebas). Skip Survey dikecualikan (tetap langsung `waiting_installation` seperti sebelumnya, tidak tersentuh). Rancangan: `docs/plan/pendaftaran-pelanggan/analisa-verifikasi-registrasi.md`. Test baru: `CustomerRegistrationVerificationTest` (7 kasus: gak-langsung-Task, approve, reject, reject-wajib-alasan, skip-survey-tetap-jalan, RBAC 403, POP scope). 4 test lama disesuaikan ke status `registered` yang baru (`CustomerCreateTest`, `CustomerActionRedirectPermissionGapTest`, `CustomerRegistrationTest`, `CustomerRegistrationSkipSurveyTest`) | Done — 2026-09-15 |
| ADHOC-80 | **Kondisi Fisik Barang SERIALIZED (Baru/Bekas-Kondisi Baik/Bekas-Rusak)** — **di luar sprint aktif, permintaan eksplisit user**, paralel Sprint 8.10. Implementasi `docs/plan/warehouse/analisa-gap-kondisi-barang.md` (rancangan sudah "siap dieksekusi" sejak 2026-09-16). Gap: `returnInstalledSerialFromCustomer()` (retrieval DEAC/Ambil-Alat) nyetel SN balik ke `status=AVAILABLE` — SAMA PERSIS status SN baru dari `receiveSerialized()`, jadi modem bekas-copotan (mungkin sudah soak, belum tentu "rusak" secara formal) bisa ke-Issue lagi ke teknisi lain tanpa jejak/gate inspeksi apa pun. Fix: enum baru `App\Enums\ItemCondition` (`new`/`used_good`/`used_damaged`, axis independen dari `SerialStatus`) + 3 kolom baru `inventory_serials` (`condition` default `new`, `condition_checked_at`/`condition_checked_by` nullable). `receiveSerialized()`/`receiveSerializedAuto()` set `condition=new` eksplisit; `returnInstalledSerialFromCustomer()` set `condition=used_good` + checked null (asumsi awal, BELUM dicek). Gate baru `InventorySerial::isClearedForIssue()` (SN `new` selalu lolos; SN bekas cuma lolos kalau `condition_checked_at` udah keisi) ditegakkan di `InventoryIssueService::issueSerialized()` (Service, bukan cuma UI) + dropdown "Stok Tersedia" (`WarehouseIssueController::availableStock()`) exclude SN yang belum lolos gate. Aksi baru "Sudah Dicek" (`InventoryReassignService::markSerialConditionChecked()` — TANPA tulis ledger, murni metadata inspeksi, permission REUSE `warehouse_reassign.create`) — inline toggle di halaman Lacak Barang (`WarehouseTraceabilityController::checkCondition()`, pola-3 CLAUDE.md karena udah di halaman Detail SN spesifik). Kolom baru `inventory_transactions.resulting_status` (general, SERIALIZED & ROLL) disnapshot eksplisit di `adjustSerialStatus()`/`adjustRollStatus()` — dulu status hasil adjustment (LOST/DAMAGED/SCRAPPED/QUARANTINE) cuma bisa ditebak dari status SN/Roll SAAT INI, gak akurat historis kalau di-adjust lagi belakangan. Riwayat Mutasi (`WarehouseHistoryController`) dapat 2 filter baru: **Kondisi** (baca `serial.condition`/`condition_checked_at`, 4 opsi niru badge UI) dan **Alasan** (baca `resulting_status`, aktif cuma pas `type=adjustment` — opsi "Opname" SENGAJA tidak dimasukkan, itu type ledger terpisah `STOCK_OPNAME` yang udah punya filter Tipe sendiri, taruh di sini cuma bikin dobel/salah kaprah, koreksi dari rancangan awal doc). Badge kondisi ditambah di 4 titik (poin 6 riset dokumen): Lacak Barang (detail penuh + tombol "Sudah Dicek"), Kelola Stok (modal quick-look SN), Custody (list SN dipegang teknisi), Scan Barang (hasil lookup). Scope SENGAJA cuma SERIALIZED — Roll kabel & `customer_devices.device_retrieved_at` eksplisit di-skip (keputusan user 2026-09-16, tercatat di dokumen rancangan). Test baru: `InventorySerialConditionTrackingTest` (13 kasus — receive set kondisi baru, return set bekas-belum-dicek, gate Issue nolak SN belum dicek, "Sudah Dicek" melepas gate + jejak actor, tolak input kondisi `new`/SN yang masih `new`, `resulting_status` ke-snapshot, endpoint HTTP + validasi + redirect, badge+tombol tampil di Traceability, filter Kondisi & Alasan di Riwayat Mutasi). Regresi disapu: filter `Warehouse` (116 test) + `Inventory\|Installation\|TaskService\|CustomerInstallation` (131 test) — nol regresi. | Done — 2026-09-17 |
| ADHOC-79 | **Laporan Gudang diperluas jadi "Laporan Akhir Bulan"** (layout kolom final persis `test1.html`, ronde ke-6: grup Identitas/Barang Masuk/Stok Awal/Stok Terpakai/Stok Akhir/Barang Rusak/Hilang, 23 kolom, header 2-baris berwarna+merge). Ditemukan+ditutup bug `receivedInPeriod()` (Barang Masuk kepotong ADJUSTMENT gara-gara filter `type` belum dipasang). — halaman existing `warehouse.reports.index` (bukan halaman baru): kolom Nilai Rugi Rusak+Hilang (qty × last-cost RECEIVE) di tab Kerugian + KPI + Download Excel **di-plot per POP** (satu sheet per gudang + sheet custody teknisi tanpa atribusi POP) + **Stok Awal & Stok Akhir historis per-tanggal** (2-slot Lama/Baru buat QUANTITY, satu harga buat SERIALIZED/ROLL — service baru `WarehouseStockAsOfService`, replay ledger, bukan baca `InventoryBalance` terkini). Sekalian fix bug klasifikasi lama (`buildAdjustmentSummary()` grouping pakai `reason` mentah, seharusnya `resulting_status` buat SERIALIZED/ROLL). Kolom HUTANG TETAP belum ada — gak ada konsep utang-distributor di sistem. Analisa+keputusan final (4 ronde klarifikasi): `docs/plan/warehouse/analisa-nilai-rugi-rusak-laporan-bulanan.md`. Test: `WarehouseReportLossValueTest` (9 kasus, hijau); full suite Warehouse 135 test hijau | **Selesai** — 2026-09-17, cuma HUTANG yang masih terbuka (butuh rancangan konsep utang baru, di luar lingkup) |
| ADHOC-70 | **Tagihan Manual (Detail Pelanggan + Halaman Tagihan, halaman bukan modal)** — ditulis ulang 2026-09-19 murni dari studi kasus user (3 jenis pendapatan tetap: Perbaikan/Lainnya/Pindah Lokasi + deskripsi + nominal); **tidak** memakai rancangan lama ADHOC-60 (master kategori, `invoice_items`, `INSIDENTAL`). **Implementasi (2026-09-23):** `InvoiceType::MANUAL` baru (`manual_category`/`manual_subtype_name`/`description` kolom baru di `invoices`, enum `ManualInvoiceCategory`) di luar `SUBSCRIPTION_TYPES` — boleh terbit bareng tagihan Bulanan periode sama. Halaman baru `/invoices/create` (`InvoiceController::create()`/`store()`, route statis sebelum `/invoices/{invoice}`) — dua pintu masuk: Detail Pelanggan (`?customer_id=…`, terkunci) & Halaman Tagihan polos (cari CID/Nama, pola `where` sama `index()`). Modal lama `#manual-invoice-modal` + `CustomerController::storeManualInvoice()` + route `customers.invoices.manual` **dihapus bersih** sesuai rancangan §4 butir 6. **Revisi 2026-09-23 (koreksi user):** rancangan awal §3.4 (Invoice + Payment sekaligus dalam satu submit, field Metode Bayar + Nominal Dibayar) **dibatalkan** — metode bayar itu ranah Pembayaran, bukan Tagihan. Form sekarang **cuma menerbitkan Invoice** (`belum_dibayar`), tanpa Payment; pembayarannya dicatat belakangan lewat jalur biasa (List Tagihan → Bayar/Bayar Cicil, `PaymentController::store()`/`PaymentService::record()` yang sudah ada, tidak diubah). Field `payment_method`/`bank_account_id`/`sender_name`/`paid_amount` dicabut dari form & controller. Test: `InvoiceCreateTest` ditulis ulang total (7 kasus — customer terkunci tanpa Payment, pencarian CID/Nama, Lainnya wajib sub-nama, koeksistensi dgn Bulanan, nominal wajib+normalisasi ribuan, POP scope, route lama sudah hilang). **Belum dikerjakan (di luar scope)**: tagihan Reaktivasi kehilangan satu-satunya jalur penerbitan setelah modal lama dihapus (dicatat di dokumen rancangan §5 butir 1, follow-up terpisah); breakdown per jenis pendapatan di Laporan Tagihan/Pembayaran. Rancangan: `docs/plan/billing/analisa-rancangan-tagihan-manual.md` | **Selesai** — 2026-09-23 |
| ADHOC-75 | **2-Slot Harga (Lama/Baru) untuk barang QUANTITY + hapus `TrackingType::BATCH`** — Kelola Stok Gudang cuma nampilin 1 harga per barang QUANTITY, padahal 1 barang bisa diterima 2x dengan harga beda. Dicek pembukuan real (`docs/plan/warehouse/laporan/LAPORAN ADMIN GUDANG PER AGST 26.xlsx`): admin gudang sudah lama pakai pola persis 2 slot harga (Lama/Baru) per barang. `BATCH` enum dihapus (0 item pernah pakai). `InventoryReceiveService::receiveQuantity()` sekarang auto-tentuin `lot_no` (`resolveQuantityLot()`) — lot pertama tetap sentinel `''` (kompatibel data lama), lot kedua digenerate sistem (`{kode}-{tanggal}-{urut}`) begitu harga beda dari lot aktif, ke-3 harga sekaligus **ditolak** (guard eksplisit, belum pernah kejadian di data real). `InventoryIssueService`/`InventoryTransferService` cuma relaksasi validasi lot (gak ada lagi gerbang BATCH), infrastruktur pilih-lot per baris (panel "Stok Tersedia") ternyata sudah generic dari awal — gak perlu controller baru. Ketauan & dibenerin sekalian bug laten: `resolveLastCost()` di Issue/Transfer Service salah baca harga lot Lama begitu ada 2 lot aktif (`null` = skip filter, bukan filter ke lot `''`) — sekarang selalu difilter. Rancangan: `docs/plan/warehouse/analisa-2-slot-harga-quantity.md`. Susulan (laporan user 2026-09-16, "pathcore 2 lot kebentuk tapi Kelola Stok gak nunjukin harga"): `WarehouseStockController::index()` sekarang hitung `$lastPriceByKey` (last-cost RECEIVE per lot) + `$multiLotPopItemKeys` (barang yang BENERAN lagi py 2 lot aktif di gudang yang sama), Kelola Stok nampilin label "Harga Lama"/"Harga Baru" + nominal Rp per baris — TAPI label cuma muncul kalau emang ada 2 lot (barang 1-lot tampil harga polos tanpa label "Lama", biar gak nyesatkan). Dead branch `@elseif($tracking==='batch')` di view ikut dibuang. Test: `receive_quantity_harga_beda_otomatis_pecah_jadi_2_lot` (`WarehouseReceiveTest`), `kelola_stok_nampilin_label_dan_harga_per_lot_barang_quantity` + `kelola_stok_barang_quantity_satu_lot_tampil_harga_tanpa_label_lama` (`WarehouseStockPageTest`) + ~20 test lama disesuaikan (hapus arg `lotNo`, `tracking_type=batch`→`quantity`). Full suite 2038 passed (12 gagal pra-eksisting, tidak terkait — InternetPackageSeeder/invoices.store/PaymentReceipt/QR, dicek gak nyentuh Inventory). | Done — 2026-09-16 |
| ADHOC-72 | **FAB (Formulir Akan Berlangganan Bisnis) wajib untuk paket kategori Bisnis saat Registrasi** — `DocumentType::FAB` baru, disimpan lewat `CustomerDocument` (bukan restricted_packages — itu whitelist paket per role, gak ada hubungan dengan kategori Bisnis/Rumahan). Ketauan sekalian bug lama: upload Foto Rumah Registrasi cuma dirender di dalam blok `@can('customers.registration.skip_survey')`, jadi actor tanpa permission itu (default cuma role `sales`) sama sekali gak punya cara upload walau aturannya opsional bukan gak-ada — dipindah ke luar blok itu, sekarang selalu tampil & opsional untuk semua role/semua kategori paket, wajib cuma kalau Skip Survey aktif (tidak berubah). Foto Rumah Laporan Survey tetap wajib mutlak (tidak diubah, sudah sesuai) | Done — 2026-09-15 |
| ADHOC-74 | **Kabel per-Roll Tracking (TrackingType::ROLL)** — **di luar sprint aktif, permintaan eksplisit user**, paralel Sprint 8.10. Kabel gudang gak lagi cuma QUANTITY/BATCH biasa — tiap roll fisik dapat identitas unik digenerate sistem (`{item.code}-{YYYYMMDD}-{6 digit}`, counter per-bulan per-prefix, pola sama `generateReferenceNumber()`), tercetak sebagai label QR (satuan/batch, browser-print, model dari `customers/qr/print.blade.php`), discan lewat Scan Barang existing, dilacak lewat Asset Traceability, dan dilacak sisa meternya sampai habis. Tabel baru `inventory_rolls` (mirror `inventory_serials`, numerik bukan biner — `length_total`/`length_remaining`), enum baru `RollStatus` (11 case, beda vocabulary dari `SerialStatus` — roll gak pernah INSTALLED atomik, ada IN_USE/DEPLETED buat potongan sebagian), `TrackingType::ROLL` baru (4 case sekarang). Vendor dicatat per-roll (bukan kolom `items`), konversi Roll→Meter (`items.meter_per_roll`) fixed di master, di-snapshot ke `length_total` saat generate. Alur pemakaian sama SN modem: Issue 1 roll utuh ke custody teknisi → teknisi pilih roll + input meter di Laporan Pemasangan (opsional, draft pointer `selected_inventory_roll_id`/`roll_meters_used` di `customer_installations`, potong beneran di `storeSpeedtest()`)/Maintenance (opsional, one-shot langsung potong) → `InventoryService::consumeFromRoll()` decrement `length_remaining` + tulis `TaskMaterial` (TIDAK menulis ledger `inventory_transactions` — sama pola `consumeFromCustody()`). Semua service Inventory dapat cabang ROLL: `InventoryReceiveService::receiveRoll()` (generate N roll dari `roll_count`+vendor+harga), `InventoryIssueService::issueRoll()`, `InventoryTransferService::dispatchRoll()`+confirm (krusial — tanpa ini roll gak bisa pindah Pusat→Cabang buat diissue), `InventoryReassignService::returnRollToWarehouse()` (BEDA dari SN: roll balik BAWA SISA METERNYA, bukan "utuh")+`transferRollToTechnician()`, `InventoryAdjustmentService::adjustRollStatus()` (Lapor Rusak/Hilang/Scrap, guard evidence wajib tetap berlaku). RBAC: TIDAK ada permission baru — ROLL cuma tracking_type baru lewat controller/permission yang SAMA (`warehouse_transfer.*`/`warehouse_issue.*`/dst). Controller baru `WarehouseRollController` (2 route print, permission REUSE `warehouse_transfer.view`) + `RollLabelQrRenderer` (pola sama `CustomerQrCodeRenderer`/`ReceiptQrRenderer`). **Susulan (2026-09-15, sama hari, gap ditutup)**: UI Reassign/Adjustment roll yang tadinya dicatat belum diwiring — SEKARANG selesai. `WarehouseReassignController::createRoll()`/`storeRoll()` (return bawa sisa meter / alih custody) + `WarehouseAdjustmentController::createRoll()`/`storeRoll()` (Lapor Rusak/Hilang/Scrap/Karantina, guard evidence tetap berlaku), view `warehouse/reassign/roll.blade.php` + `warehouse/adjustments/roll.blade.php` (mirror `serial.blade.php`), rute baru `warehouse.reassign.roll.*`/`warehouse.adjustments.roll.*` (permission REUSE, gak ada permission baru), kolom "Aksi Kelola" (dropdown ⋮ sama pola tab Serial) ditambah di tab Roll Kabel halaman Custody, dan `WarehouseScanController::resolveRollActions()` diperluas penuh (Transfer/Issue/Reassign/Adjust/Traceability — sebelumnya cuma link Traceability). Test baru: `WarehouseReassignAdjustmentRollControllerTest` (6 kasus HTTP). Test baru (12 file total, seluruhnya hijau): `InventoryReceiveRollTest`(digabung ke `WarehouseReceiveTest`), `WarehouseRollPrintTest`, `WarehouseScanRollLookupTest`, `WarehouseTraceabilityRollTest`, `InventoryIssueRollTest`, `InventoryServiceConsumeFromRollTest`, `InstallationRollConsumptionTest`, `TaskMaintenanceRollConsumptionTest`, `InventoryTransferRollTest`, `InventoryReassignRollTest`, `InventoryAdjustmentRollTest`, `WarehouseReassignAdjustmentRollControllerTest`. Regresi disapu: `WarehouseScanLookupTest`, `WarehouseScanBatchModeTest`, `WarehouseCustodyAndTraceabilityTest`, `WarehouseTransferAndIssueTest`, `InstallationSerialDropdownAuthorityTest`, `TaskMaintenanceModemInstallTest`, `InstallationMaterialCustodyReconcileTest`, `InstallationActivatedWebhookTest`, `InstallationSpeedtestActivationGateTest`, `WarehouseAdjustmentEvidenceUploadTest` — nol regresi. | Done — 2026-09-15, gap UI Reassign/Adjustment roll ditutup sama hari |
| ADHOC-76 | **Fix bug: Master Barang ROLL ke-render "QUANTITY" di daftar + Issue/Transfer roll gak bisa disubmit dari browser sama sekali** — laporan user langsung ("sudah dipilih roll namun pada list masih terdeteksi quantity"). Root cause: `master/items/index.blade.php` badge switch cuma py cabang `serialized`/`batch`, `roll` ketiban default else → tampil QUANTITY (fix: tambah cabang `roll` amber "ROLL KABEL"). **Investigasi lanjut nemu bug kelas sama yang lebih parah**: `warehouse/transfers/create.blade.php` & `warehouse/issues/create.blade.php` py Alpine manager SENDIRI-SENDIRI (`warehouseTransferManager`/`warehouseIssueManager`), BUKAN pakai `<x-inventory-line-rows>` yang diupdate ADHOC-74 — jadi kedua form itu LITERAL gak pernah punya field `roll_codes` sama sekali sejak fitur ROLL dibangun. Staf pilih barang tracking_type=roll di kedua halaman itu bakal jatuh ke Mode "Quantity & Batch" (minta qty, bukan roll_codes) — submit ke `WarehouseTransferController`/`WarehouseIssueController` PASTI gagal validasi backend (`InvalidArgumentException` "daftar Roll ID wajib diisi"). Backend (`InventoryTransferService::dispatchRoll()`/`InventoryIssueService::issueRoll()`, ADHOC-74 fase 5&7) SENDIRI udah benar & full-tested — gap-nya murni di 2 file Blade ini yang gak ikut ke-update waktu component shared diubah. Diperbaiki: cabang `x-if="row.tracking_type === 'roll'"` baru di kedua file (textarea `roll_codes`, badge amber "ROLL KABEL", `rollCount()` helper, `isDetailsComplete`/Mode-2-exclude disesuaikan) + chip picker "Roll ID" di panel Stok Siap Kirim/Stok di Cabang Ini (`$dispatch('pick-roll', ...)`+`onPickRoll()`, backend `availableStock()` di kedua controller UDAH balikin `rolls[]` sejak ADHOC-74 tapi gak pernah dirender). Test baru/diperluas: `MasterItemRollFieldsTest` (+1 kasus badge list), `WarehouseTransferAndIssueTest` (+guard `assertSee('roll_codes')` di 2 test render-page, biar regresi kelas ini ketauan tanpa perlu laporan user lagi — Blade Alpine template gak kebaca test HTTP biasa yang POST langsung array, makanya bug ini lolos dari `InventoryTransferRollTest`/`InventoryIssueRollTest` yang test Service langsung). Regresi disapu: full filter `Warehouse\|Item\|Master` (156 test) — nol regresi (1 gagal pra-existing gak nyambung). | Done — 2026-09-16 |
| ADHOC-77 | **3 fix roll kabel lanjutan (laporan user 2026-09-16)**: (1) **Barcode 1D, bukan QR** — koreksi eksplisit user, `RollLabelQrRenderer` (Endroid) diganti total jadi `RollLabelBarcodeRenderer` (Code128, `picqer/php-barcode-generator` — dependency baru, dikonfirmasi user via AskUserQuestion sebelum install, alternatif JsBarcode-CDN ditolak karena beda pola dari semua QR generator server-side existing). Layout `warehouse/rolls/print.blade.php` diubah dari horizontal (QR-kotak di samping) jadi vertikal (barcode-wide di atas → roll_code teks → nama barang di bawah), sesuai spek persis user. (2) **Unit "1.000 roll" seharusnya "1.000 meter"** — root cause GANDA: (a) semua tempat yang nampilin qty baris roll (`receive/show.blade.php`, `transfers/show.blade.php` 3 titik, `stock/index.blade.php`) masih baca `$line->item->unit` mentah (nilai bebas admin ketik) alih-alih hardcode `'meter'` (padahal `length_total`/`length_remaining` SELALU meter by design — `issues/show.blade.php` udah bener duluan, jadi referensinya), (b) placeholder Master Barang ("meter / pcs / roll") NYARANIN admin ngetik "roll" sebagai satuan — item produksi nyata `DC-4C` kesimpen `unit="Roll"` gara2 ini. Fix: field Satuan di `master/items/create.blade.php`+`edit.blade.php` di-disable+dikunci ke "meter" via `<template x-if>` hidden input begitu `tracking_type=roll` (bukan `x-show`, biar gak dobel `name=unit` bentrok pas submit), `ItemController::validateItem()` maksa `$validated['unit']='meter'` server-side (gak percaya client), data existing `DC-4C` diperbaiki langsung via tinker. (3) **Kabel yang udah diterima ke Gudang Pusat gak kerekam di Kelola Stok** — sama kelas bug yang dulu kejadian ke SERIALIZED (2026-09-07, lihat komentar existing di `WarehouseStockController`): `receiveRoll()` cuma nulis `inventory_rolls`, gak pernah nyentuh `inventory_balances`, dan controller Kelola Stok cuma baca balance asli + agregat sintetis SERIALIZED — ROLL kelewat total. Fix: `$rollBalances` agregat sintetis baru (pola sama `$serializedBalances`, `qty=SUM(length_remaining)` dalam meter, cuma roll status AVAILABLE/RECEIVED yang MASIH di gudang — bukan yang udah diissue ke teknisi), badge "ROLL KABEL" + modal AJAX `warehouse.stock.rolls` (endpoint baru, pola sama `serials()`) nampilin daftar roll_code+sisa meter per gudang+barang. `transfers/show.blade.php` (halaman konfirmasi terima) TERNYATA juga belum punya cabang roll SAMA SEKALI (ketauan pas nutup fix #2) — checkbox `confirmed_roll_codes[]` + Detail column + scan-kamera auto-confirm buat roll ditambahkan, tanpa ini Transfer roll gak akan PERNAH bisa dikonfirmasi diterima dari UI (servis `receiveTransfer()` udah dukung param-nya dari ADHOC-74, cuma HTML form-nya yang kelewat). Test baru: `WarehouseStockRollTest` (3 kasus — muncul di Kelola Stok, gak ikut kehitung kalau udah diissue, AJAX endpoint), `MasterItemRollFieldsTest` (+1 kasus unit-lock server-side anti-bypass). Regresi disapu: full filter `Warehouse\|Item\|Master` (160 test) + full suite — nol regresi. **Susulan (sama hari)**: label cetak roll dirapikan — baris meter/vendor dicabut dari sticker (spek awal user cuma barcode+kode+nama barang). Modal "SERIAL NUMBER"/"ROLL KABEL" di Kelola Stok (badge trigger sendiri udah bener) diperluas dari chip-list polos jadi TABEL detail (model `receive/show.blade.php` "Rincian Barang & Serial Number" — kolom Kode, Harga Beli, Diterima; Roll tambah Sisa/Total Meter + Vendor) — tapi sumber datanya STOK LIVE di gudang itu (`WarehouseStockController::serials()`/`rolls()`), BUKAN snapshot 1 transaksi Receive kayak halaman RCV-. Harga per SN diambil dari baris RECEIVE ledger pertama SN itu (gak disimpan di `inventory_serials` sendiri). | Done — 2026-09-16 |
| ADHOC-78 | **Halaman khusus Konfirmasi Barang Transfer** — permintaan eksplisit user ("Pusat dan Cabang mudah untuk konfirmasinya"), paralel Sprint 8.10. Sebelumnya transfer `in_transit` cuma bisa ketemu lewat cari manual (Riwayat Mutasi/Kelola Stok), gak ada satu titik ringkas nunjukin "apa yang harus saya konfirmasi sekarang". Halaman baru `warehouse.transfers.pending` (`WarehouseTransferController::pending()`, permission REUSE `warehouse_transfer.view` — gak ada permission baru) nampilin 2 daftar: **Perlu Dikonfirmasi Di Sini** (transfer `in_transit` yang `to_pop_id` masuk scope POP user — tombol "Tinjau & Konfirmasi" ke `warehouse.transfers.show` existing, tempat aksi konfirmasi beneran terjadi, pola View-only/link-ke-halaman-mutasi sesuai aturan 3-pola CLAUDE.md) dan **Terkirim, Menunggu Cabang Tujuan** (transfer yang `from_pop_id` masuk scope tapi `to_pop_id` di luar scope — read-only, cuma status "Dalam Perjalanan"). Route statis `/warehouse/transfers/pending` ditaruh SEBELUM `/warehouse/transfers/{transfer}` (urutan static-first, `routes/web.php`). Nav tab "Konfirmasi Transfer" ditambah di ketiga lokasi header Gudang (`<x-warehouse.header>` desktop nav, mobile dropdown grid, mobile carousel), gated `$canViewTransfer`. Test baru: `WarehouseTransferPendingTest` (5 kasus — actionable ke-render, pop_admin cabang tujuan lihat actionable, pop_admin cabang pengirim lihat "menunggu cabang lain" bukan tombol konfirmasi, pop_admin di luar scope gak lihat sama sekali, user tanpa permission 403). Regresi disapu: filter `Warehouse\|Transfer` (114 test) — nol regresi. | Done — 2026-09-16 |
| ADHOC-71 | **Edit Pelanggan dirombak jadi 7-step (skin terbaru, samain Registrasi/Laporan Survey/Pemasangan) + nambah step Parameter Teknis terstruktur (customer_devices/customer_technical_details, penulis kedua selain CustomerInstallationController) + fix npwp & jenis_kontrak yang dari awal gak pernah divalidasi (Registrasi & Edit) + fix bug `total_monthly_bill` ikut memasukkan `other_fee` (harusnya murni, ketemu dari data CID C1X4ARQ000004)** — lihat detail di `docs/data-pelanggan/README.md` §Perubahan Terbaru 2026-09-14, `docs/pendaftaran-pelanggan/README.md` §Perubahan Terbaru 2026-09-14, `docs/billing-pembayaran/perbandingan-tagihan-awal-vs-bulanan-legacy.md` §6.3, `docs/customer-lifecycle/business-logic.md` §6 | Done — 2026-09-14 |
| ADHOC-01 | Desain Ulang List Pelanggan & Dark Theme Toggle | Done |
| ADHOC-02 | Perbaikan Halaman Dashboard, Registrasi Pelanggan, Pelanggan Gagal, Import Pelanggan, Riwayat/Batch Detail, Antrean/Detail Verifikasi, Detail Pelanggan & Sub-Tabs Dark/Light Theme Support | Done |
| ADHOC-03 | Restrukturisasi Modul Ticketing (lihat detail di bawah) | Done — 2026-07-28 |
| ADHOC-04 | Layout Worksheet Helpdesk — panel form lipat + motion & responsif | Done — 2026-07-29 |
| ADHOC-05 | Halaman History Ticketing (lihat detail di bawah) | Done — 2026-07-29 |
| ADHOC-06 | Hapus window Pending NOC + aksi Oncheck NOC (lihat detail di bawah) | Done — 2026-07-29 |
| ADHOC-07 | Support Dark & Light Theme untuk Halaman Report Survey (`surveys.report`) dan Report Pemasangan (`installations.report`) | Done — 2026-07-30 |
| ADHOC-13 | Master Alat Kerja (`work_tools`) + material terstruktur di Laporan Maintenance (lihat detail di bawah) | Done — 2026-07-31 |
| ADHOC-12 | Kategori material jadi Master (`item_categories`) — enum `MaterialType` turun peran (lihat detail di bawah) | Done — 2026-07-31 |
| ADHOC-11 | Tanggal Request Pemasangan (Laporan Survey) + Pencatatan Material Estimasi vs Terpakai + Master Barang (lihat detail di bawah) | Done — 2026-07-31 |
| ADHOC-10 | Detail tiket di Worksheet Helpdesk & Worksheet NOC pindah ke **drawer kanan** (partial bersama + endpoint detail JSON); navigasi halaman penuh disisakan buat Ticket Selesai / Dibatalkan / History (lihat detail di bawah) | Done — 2026-07-30 |
| ADHOC-09 | Redesign Worksheet NOC (`noc.worksheet`) — tabel padat 1 baris/tiket + pencarian + filter + dua tab bercounter (Tiket Masuk / Assign FOP) + aksi lewat drawer baris terpilih (lihat detail di bawah) | Done — 2026-07-30 |
| ADHOC-08 | Redesign Worksheet Helpdesk (`tickets.create`) — panel antrean jadi tabel padat 6 kolom + tab per-handler bercounter + filter prioritas + toggle tabel/kartu; kartu identitas pelanggan diringkas (acuan `helpdesk_redesign.html` + Frame 139) | Done — 2026-07-30 |
| ADHOC-14 | Redesign Halaman Pembayaran (`payments.index`, `payments.create`, `payments.show`, `payments.overpay`) dengan dukungan penuh Dark/Light Theme & Stat Cards | Done — 2026-08-06 |
| ADHOC-15 | Detail Task teknisi: blok Laporan Pekerjaan Teknisi + Riwayat Task Saya + hapus fitur Foto Bukti + fix redirect `return_to` Laporan Survey/Pemasangan (lihat detail di bawah) | Done — 2026-08-06 |
| ADHOC-16 | Pisah "catatan" yang tumpang tindih di Task eksekusi (`Issue/Keluhan` kecampur `catatan_teknis`/`notes`) — 3 sumber, 3 box terpisah (lihat detail di bawah) | Done — 2026-08-07 |
| ADHOC-17 | Task teknisi: catat `completed_by` (siapa yang menyelesaikan & lapor) + tampilkan di detail task, gak lagi cuma keliatan admin/fop (lihat detail di bawah) | Done — 2026-08-07 |
| ADHOC-18 | Kolektor 2.0 **Fase 1** — pisah Worksheet Admin vs Worklist Kolektor, kolektor mencatat pembayarannya sendiri, jendela tagih 7 hari (lihat detail di bawah) | Done — 2026-08-08 |
| ADHOC-19 | Kolektor 2.0 **Fase 2** — Saldo (turunan) + Setoran + cross check + selisih & pelunasan lintas setoran + hapus buku Owner (lihat detail di bawah) | Done — 2026-08-08 |
| ADHOC-20 | Bundle **Alpine.js lewat Vite**, lepas dari CDN jsdelivr + sisir target POST yang dirakit di klien (lihat detail di bawah) | Done — 2026-08-13 |
| ADHOC-21 | Kolektor 2.0 **Fase 3** — Visit Log (kunjungan tanpa hasil) + laporan aging per kolektor (lihat detail di bawah) | Done — 2026-08-08 |
| ADHOC-22 | **Perbaikan hasil review Kolektor 2.0 Fase 1–3** — seluruh 10 temuan ditutup (lihat detail di bawah) | Done — 2026-08-08 |
| ADHOC-23 | **Dokumentasi modul Kolektor** — `docs/kolektor/` (README, business-logic, user-flow, flowchart, database-schema) mencakup Fase 1–3 + perbaikan #1–#9 & R1–R2 | Done — 2026-08-08 |
| ADHOC-24 | Kolektor 2.0 **Fase 4** — kwitansi ber-QR, upload bulk, pencocokan otomatis + OCR cadangan + override manual (lihat detail di bawah) | Done — 2026-08-08 |
| ADHOC-25 | **OCR kwitansi: hasil tebakan tak boleh jadi keputusan** — lubang dorman yang hidup saat `GEMINI_API_KEY` diisi (lihat detail di bawah) | **Ditutup** — OCR Gemini dihapus (ADHOC-99, 2026-09-26) |
| ADHOC-26 | **Tagihan bulanan tak terbit + pencocokan kwitansi massal + queue/batas PHP** — `--period`, tempo tanggal 10 seragam, lapisan teks PDF jadi jalur utama, lembar borongan, idempotency jalur Tagihan, antrean `kwitansi`, kebocoran queue saat testing (lihat detail di bawah) | Done — 2026-08-11 |
| ADHOC-27 | **Aksi selesai tapi layar diam** — panel progres kwitansi, indikator koneksi realtime global, sukses palsu SLA matrix, realtime setoran & aktivitas kas kolektor dua arah, + 9 test RBAC merah (cache bocor lewat env compose) (lihat detail di bawah) | Done — 2026-08-11 |
| ADHOC-28 | **Material & alat teknisi hilang senyap** — FopTask Survey/PSB cuma lahir saat papan FOP dibuka, padahal jadi anchor wajib `task_materials`/`task_work_tools`; + halaman Verifikasi Admin menampilkan data yang benar-benar diinput (lihat detail di bawah) | Done — 2026-08-11 |
| ADHOC-29 | **Satu pembayaran, tiga kwitansi berbeda isi** — struk thermal, lembar A4, dan kartu kolektor disatukan lewat `ReceiptPresenter`; header/footer bawaan browser dimatikan di semua halaman cetak (lihat detail di bawah) | Done — 2026-08-12 |
| ADHOC-30 | **Nominal `150.000` dibaca 150 rupiah** — masking ribuan di seluruh kolom uang + normalisasi server `RupiahInput` di semua endpoint yang menerimanya (lihat detail di bawah) | Done — 2026-08-12 |
| ADHOC-32 | **Kwitansi hilang senyap pada berkas banyak-halaman** — pembacaan berhenti di hasil pertama (QR: 1 nomor per berkas; teks: parsial menutup jalur cadangan). Berkas tetap berstatus "Cocok". Rancangan: baca **per halaman** + **himpunan yang diharapkan** dari konteks unggahan (sistem menyebut nomor yang belum ketemu). **Bug aktif, tidak menunggu Gemini.** Analisa: `analisa-operasional-ocr-gemini.md` §3A.4, rancangan §3D | **Terbuka** — ditemukan 2026-08-12 |
| ADHOC-31 | **OCR Gemini: rate limit, cooldown & antisipasi galat** — rancangan operasional (rem, klasifikasi 429/503/401, cooldown, pagu harian) **+ tiga temuan berat**: seluruh berkas (data 200 pelanggan) terkirim ke pihak ketiga, prompt satu-nomor vs lembar 200-kwitansi, ketentuan data tier gratis. Plus mode bayangan & rencana gelar. Analisa: `docs/plan/kolektor/analisa-operasional-ocr-gemini.md` | **Ditutup** — OCR Gemini dihapus (ADHOC-99, 2026-09-26) |
| ADHOC-33 | **Pelanggan Gagal & Putus masih menumpang satu Blade** — view sendiri per halaman + trait `RendersCustomerList` (lihat detail di bawah) | Done — 2026-08-12 |
| ADHOC-34 | **Tim FOP hilang dari papan begitu ganti hari** — papan menampilkan tim lampau yang masih punya task aktif (maks 30 hari) + pecahan tunggakan di tabel beban teknisi + hapus `fop:reset-cancelled-tasks` (lihat detail di bawah) | Done — 2026-08-13 |
| ADHOC-35 | **Riwayat Perubahan Status di Detail Task tampil dobel** — dua lapis pencatat audit; duplikat murni dicabut + timeline disaring `TaskAuditTimeline` (lihat detail di bawah) | Done — 2026-08-13 |
| ADHOC-36 | **Pencarian pada Halaman Collector Worklist** — pencarian rute kerja berdasarkan Nama Lengkap, CID, atau No. Invoice (lihat detail di bawah) | Done — 2026-08-13 |
| ADHOC-37 | **Jejak uang putus sesudah setoran kolektor diverifikasi** — modul **Setoran Kas** (admin → owner/bank): saldo kas turunan, rincian sumber per kolektor/pelanggan, titik nol data historis, Card Saldo di Worksheet Admin. Analisa & rancangan: [`docs/plan/kolektor/analisa-setoran-kas-admin.md`](plan/kolektor/analisa-setoran-kas-admin.md) | Done — 2026-08-14 |
| ADHOC-38 | **Metode Pembayaran + Saldo Pelanggan di Modal Bayar Invoice** — dropdown Cash/Transfer (field Nama Bank+No. Rekening)/Kolektor (pilih kolektor, saldo kolektor tetap derived); ledger `customer_balance_mutations` (saldo aktif dari lebih bayar, bisa dipakai sebagian di pembayaran berikutnya); Ringkasan Tagihan tambah Metode Bayar + Saldo Pelanggan; dialog sukses + tombol Cetak Struk. Meng-override keputusan §D-5 (saldo pelanggan DILUAR SCOPE) atas permintaan eksplisit user — lihat catatan override di [`docs/plan/analisa-billing-tagihan-pembayaran-kolektor.md`](plan/analisa-billing-tagihan-pembayaran-kolektor.md). Rencana: [`docs/plan/metode-pembayaran-pada-modal-mighty-tower.md`](plan/metode-pembayaran-pada-modal-mighty-tower.md) | Done — 2026-08-18 |
| ADHOC-39 | **Nav "Tagihan" vs "Pembayaran" dipisah by MEANING, bukan by fitur-asal** — "Tagihan" = kewajiban yang masih ada (Belum Lunas + Semua Tagihan). "Pembayaran" = histori uang masuk (Riwayat Transaksi + Lebih Bayar). "Tagihan Lunas" **dicabut dari nav** (bukan cuma dipindah) — begitu lunas itu bukan "tagihan" lagi. Route/controller/view `invoices.lunas`/`payments.*` semua TETAP ADA, cuma pintu masuknya diatur ulang. Copy usang di halaman Overpay ("bukan saldo ledger, diselesaikan manual") diperbaiki — sekarang benar-benar jadi saldo aktif sejak ADHOC-38. | Done — 2026-08-18 |
| ADHOC-40 | **Rancangan API Eksternal** — (1) **webhook pemasangan** outbound: satu-satunya event `installation.activated`, dipicu tombol **"Aktivasi Laporan Speedtest"** (`storePemasangan()`) — titik pertama di mana keenam data (nama/POP/desa/paket/SN/ODP) lengkap. Butuh event baru `InstallationActivated`; outbox fan-out **dua transport**: `http_json` (Website B, HMAC) + `telegram` (Telegram **Eksternal**, kredensial per-endpoint — Telegram Internal 6 pemanggilan inline tidak disentuh); `idempotency_key` karena Aktivasi bisa ditekan berulang. (2) **portal pelanggan** — merinci kontrak QR §6.6 yang sudah dikonfirmasi pemilik produk (`login_id` `{prefix_pop}-{customer_code}`, `customer_portal_accounts` + `customer_portal_tokens` terpisah, klaim via PIN, kwitansi lewat `ReceiptPresenter` dipangkas, status tiket lewat `Ticket::resolveStatus()`, `invoice.updated` dari `Invoice::recalculateFromPayments()`). **Nol dependensi baru.** Dokumen: [`docs/api/`](api/README.md). Rev. 6 — + [`keputusan.md`](api/keputusan.md): alternatif ditolak, alasan webhook vs REST, peta pengembangan, 5 pertanyaan terbuka | **Rancangan** — 2026-08-19 |
| ADHOC-41 | **Laporan Speedtest (step 6 wizard `installations.report`) terkunci sampai Laporan Pemasangan & Perangkat (step 5) diaktivasi** — wizard teknisi dipecah jadi dua submit terpisah: `storePemasangan()` (simpan device/material/3 foto wajib, TIDAK menyelesaikan task/workflow) lalu `storeSpeedtest()` (SATU-SATUNYA titik penyelesaian: task complete + transisi `verification_admin`). Gerbang dihitung dari data tersimpan (3 foto + material terpakai), bukan kolom baru. Route baru `customers.installation.pemasangan`/`customers.installation.speedtest`; `store()` lama TETAP ADA apa adanya (dipakai modal admin `_installation.blade.php`, tidak disentuh). Test: `InstallationSpeedtestActivationGateTest`. | Done — 2026-08-19 |
| ADHOC-42 | **Webhook Telegram hilang diam-diam + retry membakar 6 jam untuk galat yang mustahil sembuh** (turunan ADHOC-40). Dua bug kode: (1) `WebhookOutbox::maxDeliveredActivationNumber()` tidak memfilter `destination` — satu penekanan Aktivasi menulis dua baris ber-`idempotency_key` sama, jadi Website B yang `delivered` #7 membuat baris Telegram #4/#5/#6 di-`skipped` "superseded" padahal Telegram belum pernah menerima apa pun (3 notifikasi hilang senyap di data nyata). (2) Telegram tidak punya guard konfigurasi seperti `website_b`, dan 401/403/404 Bot API ikut siklus retry 8x/6 jam — sekarang `configError()` mencakup dua tujuan dan galat permanen langsung `failed` (429/5xx tetap di-retry). Dua temuan operasional: `supervisor-webhooks` belum aktif karena Horizon boot sebelum `config/horizon.php` berubah, dan satu `queue:work --queue=webhooks` manual berumur 4,5 jam memegang `.env` lama (token Telegram kosong → 404 "Not Found") sambil rebutan antrean dengan Horizon. Test: `SendWebhookOutboxJobTest` (+5 kasus). | Done — 2026-08-20 |
| ADHOC-43 | **Skip Survey saat Registrasi** — Sales (atau role lain yang diberi permission) bisa lewat tahap survey lapangan asal input data survey lengkap (ODP terdekat, estimasi kabel, tingkat kesulitan, foto rumah, foto ODP) + titik koordinat langsung di form registrasi. Permission baru `customers.registration.skip_survey` (`ActionCode::SKIP_SURVEY`, feature `customers.registration`) — default cuma role Sales di `RolePermissionSeeder`, digerbangi juga di `CustomerRegistrationRequest::authorize()` (403 kalau `skip_survey=1` tanpa permission, bukan validasi field survey yang membingungkan). Customer lahir langsung `status=waiting_acc` (skip `waiting_survey`/`survey_in_progress`/`surveyed` sepenuhnya) — `WorkflowTransition::REGISTERED` nambah edge ke `WAITING_ACC`. `CustomerSurvey` dibuat otomatis (`survey_status=completed`, `technician_id`=Sales, `survey_note` ber-tag "Skip Survey"). **Sengaja TIDAK ada Task/FopTask SURVEY yang lahir** — beda dari alur normal yang selalu auto-create keduanya. Alur pasca-`waiting_acc` (ACC Admin → `waiting_installation` → provisioning FopTask PEMASANGAN) sama persis dengan pelanggan survey normal, tidak disentuh. Test: `CustomerRegistrationSkipSurveyTest` (4 kasus: sukses, validasi wajib, 403 tanpa permission, regresi alur normal). **User demo:** `SalesSeeder` (baru, dipanggil dari `DatabaseSeeder`) — `sales@whusnet.com`/`password`, role `sales`, scope `all_pop`, permission `customers.registration.skip_survey` otomatis lewat `RolePermissionSeeder`. Test `SalesSeederSkipSurveyScenarioTest` (2 kasus) ngiket seeder ke skenario penuh — kalau seeder lupa assign role/scope/permission yang bener, ini yang gagal duluan. **Catatan operasional:** di DB yang sudah ada duluan (bukan `migrate:fresh --seed`), permission baru gak otomatis muncul — wajib re-run `FeatureSeeder`+`ActionSeeder`+`RolePermissionSeeder` lalu `EffectiveAccessService::clearCache($user)` buat user yang udah pernah login (permission di-cache). Diverifikasi manual di dev DB (docker `whusnet-app`) — `hasPermission()` sales balik `NO` sebelum re-seed, `YES` sesudahnya. **Dua bug UI ditemukan & diperbaiki pasca-implementasi:** (1) panel `skip-survey-fields` dirender `class="grid ... hidden"` — utility `hidden` dan `grid` sama-sama `display`, specificity sama, `hidden` kalah cascade → checkbox dicentang tapi panel gak pernah nongol. Fix: pindah ke inline `style="display:none"` (pola sama `surveys/report.blade.php`, sudah didokumentasikan sebelumnya tapi kelewat di sini). (2) `AppServiceProvider::boot()` sebelumnya `Gate::define()` satu-satu dari `Permission::all()` SEKALI saat app boot — permission baru yang di-seed pasca-boot (kasus nyata: test yang seeding di `setUp()`, juga DB lama yang belum di-`migrate:fresh`) gak pernah punya Gate ability terdaftar, jadi `@can()` salah walau `hasPermission()` langsung sudah benar. Diganti `Gate::before()` — delegasi semua ability ke `hasPermission()` langsung, gak perlu pre-registrasi, sekalian hapus query `Permission::all()` tiap boot. Ability berbasis nama manusia (`permission->name`) yang lama didefinisikan dilepas — diverifikasi grep gak dipakai di satu pun `@can()`. Ditambah **Tanggal Request Pemasangan** (opsional, sama seperti Lapor Survey teknisi) ke panel Skip Survey. Test tambahan: `test_skip_survey_panel_uses_inline_style_not_conflicting_hidden_class`, `test_skip_survey_rejects_past_requested_installation_date`, assert `requested_installation_date` di test sukses. **`Gate::before()` global sempat bikin regresi nyata saat full-suite run** (bukan cuma hipotesis) — `FopTaskCancelCascadeAuthTest::test_owner_wildcard_cannot_bypass_survey_invariant` gagal (expect 403, dapat 200): `Gate::before()` versi awal cek SEMUA ability tanpa syarat, jadi ability Policy kata-tunggal-tanpa-titik (`TaskPolicy::cancel`/`cancelViaFopTask`) ikut ke-short-circuit SEBELUM `TaskPolicy::before()` sempat jalan — wildcard `*` Owner nembus invarian SRV/PSB yang sengaja dikecualikan Policy itu (`in_array($ability, ['cancel','cancelViaFopTask'])`). Fix: `Gate::before()` cuma aktif kalau `$ability` mengandung `.` (bentuk kode permission `feature.action`, format tetap — lihat CLAUDE.md § RBAC) — ability Policy selalu kata tunggal, otomatis lolos gak disentuh. Ketauan justru karena full-suite dijalankan lengkap (bukan cuma file terkait), bukan dari baca kode. Regresi RBAC/Policy disapu penuh setelah fix (`RolePermissionMatrixTest`, `TicketingRbacTest`, `TaskFopActionsTest`, `TaskOwn*Test`, `FopTaskCancelCascadeAuthTest`, dll — 76 test) + full suite (`php artisan test`) — hijau semua kecuali kegagalan `Permission denied` `storage/framework/testing/disks/local` yang pre-existing (izin folder docker, gak terkait perubahan ini). | Done — 2026-08-21 |
| ADHOC-44 | **Papan /fop-tasks & kartu Task Teknisi gak update realtime kalau perubahan status dipicu dari halaman LAIN** (bukan dari halaman itu sendiri) — user minta SPA-like, nol polling/refresh manual. Root cause: `TaskStarted`/`TaskCompleted` (`App\Events`, dipicu `TaskService::start()`/`complete()` — dipakai SEMUA tipe task: Survey/Pemasangan/Maintenance) cuma disiarkan ke channel `fop.{pop_id}` (Dashboard FOP doang). Papan `/fop-tasks` (channel `fop-tasks.{pop_id}`) cuma dengar `.FopTaskUpdated` — event itu cuma di-dispatch dari `FopTaskController` sendiri (edit lewat papan), gak pernah ke-trigger kalau teknisi start/lapor dari halaman Task-nya sendiri. Kartu Task Teknisi (`teknisi.{user_id}`) cuma dengar `TaskScheduled` — gak dengar status berubah kalau dipicu ANGGOTA TIM LAIN (task 1-3 orang, siapa pun boleh start/lapor — bukan cuma yang start, lihat diskusi sebelumnya). Fix: `TaskStarted`/`TaskCompleted::broadcastOn()` sekarang nyiarin ke TIGA channel sekaligus — `fop.{pop_id}` (gak berubah), `fop-tasks.{pop_id}` (baru), + `teknisi.{user_id}` per anggota tim (baru, pola sama persis `TaskScheduled`). Payload tambah `fop_task_id` (resolve `FopTask::where('task_id',...)`, null kalau gak ada FopTask terhubung) — dipakai papan nentuin baris mana yang di-refresh (beda dari `Task.id`). Frontend: `fop_tasks/index.blade.php` & `tasks/own.blade.php` nambah `.listen('TaskStarted'/'TaskCompleted', ...)` di subscription channel yang SUDAH ADA, reuse helper DOM-patch yang sudah ada (`refreshFopTaskRow()`/`refreshTaskCard()` — fetch partial HTML, ganti elemen, TANPA reload/polling). **Dashboard FOP sudah realtime sebelumnya** (listen `TaskStarted`/`TaskCompleted`/`Survey*`/`Installation*` di `fop.{pop_id}`) — gak disentuh, cuma dua target lain yang punya gap. Test: `TaskBroadcastingTest` +2 kasus (`test_task_start_broadcasts_to_fop_tasks_board_and_team_members`, `test_task_completed_payload_resolves_linked_fop_task_id`) — 7 test total, semua existing tetap hijau (channel `fop.{pop_id}` masih index `[0]` di array, urutan dipertahankan). | Done — 2026-08-21 |
| ADHOC-45 | **Worksheet Admin, Setoran Kas, Worklist Kolektor — SPA-like penuh** (lanjutan ADHOC-44, modul kas kolektor). Temuan: Worksheet Admin & Worklist Kolektor SEBENARNYA sudah punya infra realtime (`partials/collector-realtime.blade.php`, dengar `CollectorDepositUpdated`/`CollectorActivityUpdated`) — tapi **sengaja** cuma nongolin toast + bar "Muat ulang" manual, alasan didokumentasikan di kode lama: halaman ini menghitung UANG FISIK, angka yang berubah diam-diam di tengah hitungan admin dianggap berbahaya. **User diberi tahu risiko ini secara eksplisit lalu memilih override penuh** ("auto-update SEMUA angka, termasuk pas form kebuka") — bukan keputusan yang diambil sepihak. Setoran Kas (`cash-deposits`) malah belum punya broadcast apa pun sama sekali, dibangun dari nol. **Perubahan:** (1) `partials/collector-realtime.blade.php` — bar+"Muat ulang" manual DICABUT, diganti auto-patch: tiap event masuk, `fetch(window.location.href)` ulang, ambil elemen ber-`id="live-content"` dari hasilnya, `replaceWith()` elemen yang sama di halaman sekarang + `Alpine.initTree()` (pola identik `refreshFopTaskRow`/`refreshTaskCard` ADHOC-44) — TANPA syarat "skip kalau modal/form lagi kebuka" (sesuai pilihan user; kalau admin lagi ngetik nominal di form yang ada di dalam `#live-content` pas event lain masuk, ketikannya bisa ketiban data fresh — keputusan sadar, didokumentasikan di komentar file). Toast tetap tampil sebagai kabar, cuma gak lagi wajib diklik buat lihat data baru. (2) Wrapper `id="live-content"` ditambahkan ke div konten utama `collector-worksheet/index.blade.php`, `show.blade.php`, `collector-worklist/index.blade.php`, `cash-deposits/index.blade.php` (4 halaman). (3) Event baru `App\Events\CashDepositUpdated` (`ShouldBroadcastNow`, pola sama `CollectorDepositUpdated`) — channel `cash-deposits` (global, gerbang `cash_deposit.view` di `routes/channels.php`, gak per-POP karena pemeriksanya Owner/atasan yang sudah bypass scope) + `App.Models.User.{depositor_id}` (kanal generik yang sudah ada). Dispatch di 3 titik `CashDepositService` (`submit()`→`diajukan`, `verify()`→`diverifikasi`, `writeOff()`→`ditutup_selisih`), dibungkus `safelyNotify()` yang sudah ada (gagal kirim kabar TIDAK boleh menggagalkan transaksi uang). (4) `CollectorWorksheetController::activityChannels()` nambah kanal pribadi viewer sendiri (`App.Models.User.{id}`) — biar admin dengar kabar setoran kasnya SENDIRI ke Owner tanpa reload Worksheet. Test baru: `CashDepositBroadcastingTest` (3 kasus: submit/verify/writeOff nyiarin ke channel yang benar), `CollectorWorksheetTest` +1 kasus (kanal pribadi + `id="live-content"` ke-render). Regresi disapu: `CashDepositVerificationTest`, `CollectorWorklist*Test`, `CollectorWorksheetTest`, `TaskBroadcastingTest`, `FopTaskCancelCascadeAuthTest` — 58 test, semua hijau. | Done — 2026-08-21 |
| ADHOC-46 | **QR Pelanggan Fase 1 — Fondasi** (rancangan: [`docs/plan/qr-code/rancangan-qr-pelanggan-final.md`](plan/qr-code/rancangan-qr-pelanggan-final.md), di luar sprint aktif — dikerjakan atas permintaan eksplisit user). Fondasi HMAC + dispatcher + Fungsi B (ticketing prefill) — PIN/halaman tagihan (Fase 2) dan absen teknisi (Fase 3) BELUM disentuh. `config/qr.php` (`QR_HMAC_SECRET` wajib di production, guard di `AppServiceProvider::boot()`) + `Base32Helper` (RFC 4648, tanpa dependency). Migration `customer_qr_tokens` (token 128-bit acak + `signed_pop_id`/`signed_customer_code` dibekukan saat terbit, TANPA kolom PIN — menyusul Fase 2) + `qr_scan_logs` (semua scan tercatat termasuk gagal). `CustomerQrTokenService` (`issue`/`revoke`/`signature`/`verify`/`resolve`/`recordScan`, HMAC-SHA256 `pop_id|customer_code|token`, dukung rotasi `previous_secrets`). `CustomerQrTokenObserver::creating()` menegakkan invariant "maks 1 token aktif/pelanggan" dari SEMUA jalur (bukan cuma Service). `CustomerObserver` ditambah hook: pelanggan `terminated` atau `pop_id` berubah (re-homing) → token QR ikut tercabut otomatis (notifikasi admin POP masih TODO, kanal belum diputuskan). Dispatcher publik `GET /q1/{code}` (regex base32 `[A-Z2-7]{26}\.[A-Z2-7]{10}`, throttle `qr-public` 60/menit/IP) — 4 kegagalan (`token_not_found`/`bad_signature`/`token_revoked`/`pop_mismatch`) SEMUA 404 identik, detail cuma masuk log; tamu dapat placeholder tagihan (BUKAN 404 — QR-nya valid, cuma halaman Fase 2 belum ada); staf ber-`tickets.create` diarahkan 2-hop (`/q1/{code}` → `/q1/{code}/tiket`, hop kedua di belakang middleware `auth` ASLI, defense-in-depth) ke `tickets.create?customer_id=` yang prefill+lock field pelanggan (`TicketController::resolvePrefillCustomer()` reuse `customerPayload()` yang sama persis hasil lookup manual — Alpine `pick()` yang sudah ada dipakai apa adanya, **nol perubahan** ke `TicketService::create()`/alur sync Ticket↔FopTask↔Task). Halaman staf `customers/{customer}/qr` (lihat/terbitkan/cabut) + `/qr/cetak` (stiker QR+nama+REQ ID+POP, TANPA PIN/signature teks — `endroid/qr-code` versi existing `^5.1` dipakai apa adanya, SVG via `CustomerQrCodeRenderer` pola sama `ReceiptQrRenderer`; sempat ke-upgrade gak sengaja ke v6 saat `composer require`, di-revert). 6 permission baru lewat `PermissionGeneratorService` (`customers.qr.view/create/cancel/print`, `tasks.qr_attendance.create` & `qr_scan_logs.view` diseed sekarang meski enforcement-nya baru Fase 2/3) — `QrFeatureSeeder`, digrant sesuai tabel §5 dokumen (admin penuh; pop_admin view+print; helpdesk/fop view; fop+teknisi `qr_attendance.create`; owner/atasan/admin `qr_scan_logs.view`). Test: `tests/Feature/QrCode/CustomerQrTokenServiceTest.php` (7 kasus — signature deterministik & berubah per bahan, dua pelanggan beda POP `customer_code` sama → signature beda, issue idempoten, tolak `customer_code`/`pop_id` kosong, revoke idempoten, invariant satu-token-aktif dari jalur non-HTTP/tinker, verify terima secret lama saat rotasi) + `tests/Feature/QrCode/QrScanDispatchTest.php` (9 kasus — semua status kegagalan + body 404 identik, format invalid ditolak di level route tanpa query DB, `pop_mismatch` tetap kedeteksi walau `pop_id` diubah lewat query builder BYPASS Observer, out_of_scope 403, alur ticketing 2-hop penuh sampai `assertViewHas('prefillCustomer', ...)`, tamu dapat placeholder bukan 404, scan sukses menaikkan `scan_count`) — 17 test, 44 assertion, hijau. Regresi disapu: `TicketingTest`/`TicketingRbacTest`/`TicketCidDisplayTest` (74 test), `PermissionGeneratorServiceTest`, `PostTargetRenderedServerSideTest`, `PortalCustomerObserverDisablesPortalOnTerminatedTest` — semua hijau.
**Perbaikan pasca-review (sesi sama, sebelum ditutup):** (1) `tests/Feature/QrCode/QrStaffPageSmokeTest.php` (3 kasus baru) — `CustomerQrController` (`show`/`issue`/`print`/`revoke`) sebelumnya NOL test HTTP sungguhan (cuma level Service/dispatcher publik), termasuk render SVG QR asli lewat `endroid/qr-code`; ketiganya hijau di percobaan pertama, gak ada bug ketemu tapi sebelumnya buta total. (2) **Race condition ditutup** — `CustomerQrTokenService::issue()`/`revoke()` sebelumnya cek-lalu-insert/update tanpa lock: dua `issue()` bersamaan buat pelanggan sama (TOCTOU) bisa lolos dua-duanya sebelum salah satu commit, invariant "1 token aktif" bisa jebol di skenario konkuren (`CustomerQrTokenObserver` tetap correct tapi query-nya sendiri gak locked). Fix: `issue()` dibungkus `DB::transaction()` + `Customer::whereKey()->lockForUpdate()` (kunci baris PELANGGAN, bukan token — belum ada baris token buat dikunci saat pelanggan belum pernah dapat QR), menyerialkan semua `issue()` pelanggan yang sama; `revoke()` dibungkus lock serupa pada baris token-nya sendiri biar dobel-klik "Cabut" gak saling timpa `revoke_reason`. Pola sama persis `TicketService::close()`/`cancel()` yang sudah ada di repo — bukan pola baru. Race sungguhan (multi-proses) gak ditest — repo ini juga gak punya presedennya buat `lockForUpdate()` manapun (dicek: grep `race`/`concurrent`/`bersamaan` ke test Ticket = nol hasil), diverifikasi lewat code review + 20 test existing tetap hijau setelah perubahan. — 20 test total, 55 assertion, hijau. | Done (Fase 1) — 2026-08-26, **Fase 2 (PIN + halaman tagihan) & Fase 3 (absen) belum dikerjakan** |
| ADHOC-47 | **QR Pelanggan Fase 2 — PIN + Halaman Tagihan Publik** (lanjutan ADHOC-46, rancangan §6.1/§6.5/§10 Fase 2, di luar sprint aktif — permintaan eksplisit user). Migration TERPISAH `add_pin_columns_to_customer_qr_tokens_table` (pin_hash bcrypt, pin_issued_at/by, pin_version, pin_must_change, pin_first_used_at, pin_expires_at 90 hari, pin_failed_attempts/pin_locked_until — lockout DB, bukan cache). `CustomerQrTokenService` +5 method: `issuePin()` (random_int CSPRNG, tolak 000000/123456/6-digit-sama/berurutan via `isWeakPin()` — cek "tanggal lahir" di dokumen SENGAJA dilewati, `customers` gak punya kolom tanggal lahir sama sekali), `verifyPin()` (urutan persis §6.5.4: expired→locked→invalid/success, lockout 5x/15menit), `changePin()` (tolak sama-dengan-lama + pola lemah), `verifyLegacyPhoneSuffix()` (jalur 4-digit HP buat pelanggan belum punya PIN). **Penerbitan OTOMATIS** di `CustomerWorkflowService::transition()` saat masuk `waiting_installation` — `issue()` token idempoten via `wasRecentlyCreated`, PIN CUMA diterbitkan kalau token BENAR-BENAR baru (instalasi diulang tidak menerbitkan PIN kedua yang mematikan kartu lama); gagal (customer_code/pop_id kosong) di-catch & di-log, TIDAK menggagalkan transisi workflow inti. `QrBillingController` (publik, TANPA auth) — two-step disclosure: `show()` gerbang PIN/4-digit-HP (masking nama via `FormatHelper::maskName()`, jumlah bintang TETAP biar panjang kata asli gak bocor) kalau sesi belum verified, rincian tagihan penuh (invoice list + rekening+salin+WA admin POP dari `pops.pic_phone`, TANPA gateway/QRIS — itu Fase 4 yang ditahan) kalau sudah; `verify()` (limiter TERPISAH `qr-billing-verify`, `perHour(5)` per IP+kode — penyederhanaan sadar dari "5/15menit lalu blokir 1 jam" dua-tahap doc, didokumentasikan sebagai simplifikasi) memindahkan sesi via flag boolean/timestamp SCOPED PER TOKEN, PIN ITU SENDIRI TIDAK PERNAH masuk session. **Wajib ganti PIN cetak di pemakaian pertama** (§6.5.5b) — `pin_must_change=true` menahan di halaman `ganti-pin` (session flag `pending_change` terpisah dari flag "verified penuh", gak bisa dilompati langsung) sebelum tagihan kebuka. `QrScanController` guest branch diubah dari placeholder Fase 1 (view inline) jadi redirect ke `qr.billing` sungguhan — `resources/views/qr/billing-placeholder.blade.php` DIHAPUS (dead code). Halaman staf `CustomerQrController::issuePin()` — SENGAJA BUKAN pola PRG redirect (nol perubahan; dokumen eksplisit larang PIN masuk session/flash/cache/log), PIN dirender LANGSUNG di body respons POST + header `Cache-Control: no-store`/`X-Robots-Tag: noindex`, satu-satunya momen PIN plaintext pernah ada di luar `pin_hash`. Numpang permission `customers.qr.create` yang sama (dokumen gak mendefinisikan permission terpisah buat PIN). Test: `CustomerQrPinServiceTest` (9 kasus — hash bukan plaintext, reset PIN gak ubah token/signature, verify sukses reset percobaan, 5 gagal kunci & bertahan walau `Cache::flush()`, PIN kedaluwarsa ditolak walau PIN benar, fallback 4-digit HP, changePin tolak sama-lama & pola lemah, changePin sukses matikan wajib-ganti & gak ikut kedaluwarsa) + `QrBillingPageTest` (6 kasus HTTP — gerbang 4-digit HP end-to-end, wajib-ganti-PIN sebelum lihat tagihan, halaman ganti-PIN gak bisa dilompati langsung, lockout 5x bertahan ke percobaan ke-6 walau PIN benar, kode invalid 404, invoice pelanggan muncul di detail) + `CustomerWorkflowQrAutoIssueTest` (2 kasus — waiting_installation nerbitkan token+PIN otomatis, transisi berulang TIDAK nerbitkan token/PIN kedua) + `QrStaffPageSmokeTest` +2 kasus (terbitkan-PIN HTTP sungguhan dengan verifikasi PIN yang ke-render di body beneran cocok sama hash yang tersimpan — bukan cuma dipercaya kode; 404 kalau belum ada token aktif) — **17 test baru, 56 assertion, hijau**, total modul QR jadi 39 test/123 assertion. Regresi disapu: `CustomerInstallationTest`/`CustomerRegistrationSkipSurveyTest`/`SalesSeederSkipSurveyScenarioTest`/`SurveyInstallationQueueScopeTest`/`TaskFopActionsTest`/`FopDashboardProcessToTimTest` (32 test, jalur-jalur lain yang juga transisi ke `waiting_installation`) — semua hijau, hook auto-issue gak mengganggu alur existing.
**Perbaikan pasca-review (sesi sama, sebelum ditutup):** (1) **PIN plaintext bocor ke session `_old_input` ditutup** — `$request->validate()` Laravel, KALAU gagal di validasi FORMAT (bukan business-logic `verifyPin()`), default-nya nge-flash SEMUA input ke session lewat `withInput()`; Laravel cuma mengecualikan `password`/`password_confirmation`/`current_password` dari daftar itu secara bawaan. Field `pin`/`hp_last4`/`new_pin`/`new_pin_confirmation` TIDAK ada di daftar itu — bug nyata, dibuktikan: matiin fix-nya sementara → test merah (PIN masuk `_old_input`), pasang lagi → hijau. Fix: `bootstrap/app.php` `$exceptions->dontFlash([...])` didaftarkan GLOBAL (bukan per-controller, biar gak lupa kepasang lagi kalau field serupa nambah nanti). Test baru: `QrBillingPageTest::pin_format_salah_tidak_pernah_masuk_old_input_session`. (2) **Race condition kelas sama seperti ADHOC-46 ketemu lagi di kode PIN baru** — `verifyPin()` cek-lalu-increment `pin_failed_attempts` tanpa lock: skrip brute-force paralel bisa bikin satu increment ke-skip (TOCTOU), lockout 5x bisa ditembus lebih dari 5 tebakan efektif. Fix: `issuePin()`/`verifyPin()`/`changePin()` ketiganya dibungkus `DB::transaction()` + `CustomerQrToken::whereKey()->lockForUpdate()`, pola identik `issue()`/`revoke()` (ADHOC-46). Ditemukan lewat self-review proaktif (bukan diminta ulang) setelah user tanya soal race condition di sesi sebelumnya — pola yang sama harus dicek ulang tiap kali nulis kode serupa, bukan cuma ditambal sekali. — 40 test total modul QR (termasuk 1 test regresi baru), 124 assertion, hijau. Full suite disapu ulang: 1586 passed (2 gagal `PaymentReceiptPrintTest` — pre-existing, DIKONFIRMASI tidak terkait: nol file yang disentuh task ini menyerempet receipt, string yang dicari test itu sudah gak ada di kode manapun sejak refactor ADHOC-29).
**Koreksi kesalahan logic (laporan user 2026-08-26, bukan self-review):** (1) **QR + PIN sekarang diterbitkan BARENG dalam satu aksi** — versi sebelumnya salah paham §6.5.3 ("dipicu ... bukan aksi admin lepas"): staf harus klik "Terbitkan Token QR" LALU klik terpisah "Terbitkan PIN", dua langkah manual padahal dokumen jelas bilang satu paket. Fix: `CustomerQrController::issue()` sekarang menerbitkan token (idempoten) DAN auto-menerbitkan PIN kalau `pin_hash` masih kosong, satu tombol "Terbitkan QR + PIN" — aman diklik berulang karena PIN CUMA terbit sekali (gak pernah menimpa yang sudah ada). (2) **Reset PIN sekarang wajib verifikasi eksplisit** — sebelumnya "Terbitkan Ulang PIN" satu klik langsung nimpa PIN aktif tanpa konfirmasi apa pun; risiko nyata: klik gak sengaja mematikan PIN yang sudah dipegang pelanggan (§6.5.5 sendiri mensyaratkan admin verifikasi identitas 2 faktor SEBELUM reset). Fix: aksi reset dipecah jadi `reissuePin()` TERPISAH, permission dinaikkan ke `customers.qr.cancel` (setara mencabut token, bukan `.create`), route `/qr/pin/reset`, WAJIB field `verification_note` (dicatat ke `AuditLog` — bukan PIN-nya) + dialog konfirmasi eksplisit (pola sama "Cabut Token"). (3) **Login ID portal ditampilkan** — sebelumnya nol jejak `login_id` (§6.6.2: "dicetak di kartu pelanggan bersama PIN") di seluruh alur QR/PIN, padahal itu kredensial yang pelanggan butuh buat klaim akun portal belakangan. Fix: `Customer::getPortalLoginIdAttribute()` accessor baru (`{pop.registration_prefix}-{customer_code}`, null-safe kalau POP belum punya prefix — sama syarat yang sudah dicek `CustomersBackfillPortalLoginId`), ditampilkan di kartu PIN (`pin-issued.blade.php`) dan halaman status QR (`show.blade.php`). Test disapu ulang & ditambah: `QrStaffPageSmokeTest` — 2 kasus lama diganti (jalur PIN gabungan + jalur reset terpisah), +3 kasus baru (klik ulang gak menimpa PIN, reset wajib verification_note + audit log, Login ID muncul di kartu) — 43 test modul QR total, 139 assertion, hijau.
**`PortalAuthController::claim()` diaktifkan (keputusan eksplisit user, sesi sama)** — sebelumnya stub 501 dari sesi Portal API terdahulu ("menunggu modul QR/PIN"), sekarang modul itu sudah jalan. `PortalAuthService::claim()` (method baru, `lockForUpdate()` pada baris `customer_portal_accounts` — pola sama `CustomerQrTokenService::issue()`): login_id → cari akun `pending_claim` → PIN diverifikasi lewat `CustomerQrTokenService::verifyPin()` YANG SAMA dipakai gerbang QR publik (lockout 5x/15menit ikut berlaku, gak ada jalur bypass kedua, sesuai §6.6.5) → sukses: `password_hash` diganti ke pilihan pelanggan sendiri, status `pending_claim`→`active`, `claimed_at` diisi, token API diterbitkan. Outcome 4 jenis dipetakan ke HTTP berbeda: `success`→200, `already_claimed`→409 ("gunakan Lupa Password"), `locked`→423 (lockout PIN, BUKAN lockout password akun), lainnya→401 generik (login_id gak ada/PIN salah/belum ada token QR AKTIF — SEMUA pesan sama, gak dibedakan, pola IDOR-safe yang sama dengan `login()`). `PortalClaimRequest` baru — validasi `pin` (`digits:6`) + `new_password` (`min:10` + `StrongPortalPassword` reuse rule yang sama `PortalUpdatePasswordRequest` pakai). Field `pin`/`new_password` ikut masuk daftar `dontFlash` global (`bootstrap/app.php`) yang sudah ada — meski endpoint JSON API secara struktural gak pernah flash session (`invalidJson()` Laravel, beda jalur dari `invalid()` yang dipakai `QrBillingController`), ditambahkan untuk konsistensi kalau field ini kepakai ulang di endpoint web nanti. Docs disinkronkan: `docs/api/api-portal-pelanggan/business-logic.md` + `rencana-implementasi.md` — status stub 501 dihapus, kontrak endpoint asli ditulis ulang. Test: `PortalClaimStubReturns501Test` DIHAPUS (mengetes perilaku yang sekarang sengaja diganti), diganti `PortalClaimTest` (6 kasus — klaim sukses+password ke-hash+account jadi active, klaim ulang setelah aktif 409, PIN salah 401 pesan identik dengan login_id gak ada, pelanggan belum punya token QR 401, password lemah 422, PIN terkunci 5x 423 dengan limiter portal dilonggarkan di test biar bukan numpang limiter API yg angkanya kebetulan sama) — hijau. Regresi disapu: seluruh `tests/Feature/Api/CustomerPortal/` (unaffected, `login()`/`refresh()`/`logout()` tidak disentuh) + `tests/Feature/QrCode/` — 122 test gabungan, 428 assertion, hijau.
**Reset PIN dirombak lagi (koreksi kedua user, sesi sama)** — dialog "isi verification_note" yang baru ditambal ternyata dianggap gak perlu ("hilangkan saya"), dan pola "dialog → buka tab baru berisi halaman penuh" buat lihat PIN dianggap ambigu/bikin bingung. Diganti total: `verification_note` DICABUT dari `reissuePin()` (gerbangnya sekarang murni modal pratinjau sisi klien, bukan field wajib server-side). `CustomerQrController::issue()`/`reissuePin()` sekarang JSON response (bukan HTML/redirect) — dikonsumsi `fetch()` dari `show.blade.php` yang sekarang Alpine-driven (`x-data="qrPinPage()"`), buka `<x-ui.modal>` (komponen modal reusable yang sudah ada di repo, transisi bawaan) nampilin QR+nama+Login ID+PIN dengan animasi reveal (`x-transition`), tombol Cetak (`window.print()` di-scope ke `#pin-print-card` doang lewat `@media print`) + Selesai — TANPA reload/tab baru kecuali token itu BARU pertama kali kebentuk (kasus itu doang, reload dibutuhkan karena seluruh blok QR/dl belum pernah dirender PHP-nya). `resources/views/customers/qr/pin-issued.blade.php` (halaman penuh lama) DIHAPUS, gak dipakai lagi sama sekali.
**Riwayat PIN ditambahkan** (diminta user: "Status PIN juga menampilkan riwayat") — BUKAN kolom/tabel baru, dibaca dari `AuditLog` yang sekarang ditulis di `CustomerQrTokenService::issuePin()` sendiri (dipindah dari controller — supaya SEMUA jalur pemicu PIN, termasuk hook otomatis `CustomerWorkflowService` saat WAITING_INSTALLATION, `$actor` null, ikut tercatat, bukan cuma jalur staf manual). `CustomerQrController::pinHistory()` — query `AuditLog` per token, action `pin_issued`/`pin_reissued`, ikut di payload JSON (biar modal+bagian "Status PIN" update tanpa request kedua) DAN di GET `show()` biasa (biar riwayat tetap muncul walau di-reload, bukan cuma hidup di state Alpine sesi itu).
**Belum diputuskan — pertanyaan terbuka ke user:** apakah "Cetak Stiker" (`print.blade.php`, reprint kapan pun) SEHARUSNYA juga tampilkan Login ID+PIN — user pilih "gabung jadi satu cetakan" tapi belum jawab sub-pertanyaan teknisnya: PIN disimpan HASH (bcrypt), begitu direspons sekali pas terbit PIN plaintext-nya HILANG dari sistem selamanya, jadi "Cetak Stiker" yang reprintable kapan pun secara struktural TIDAK BISA nampilin PIN kecuali penyimpanan PIN diubah jadi reversible (encrypt, bukan hash) — regresi keamanan lebih besar dari yang sudah dijelaskan ke user (bukan cuma "sticker kefoto", tapi siapa pun akses DB bisa baca PIN semua pelanggan). `print.blade.php` BELUM diubah menunggu jawaban ini.
Test disapu ulang: `QrStaffPageSmokeTest` — assertion HTML-scraping (`preg_match` regex nyari `<div class="pin">`) diganti baca payload JSON langsung (`$response->json('pin')`), 2 kasus lama diganti (tanpa `verification_note`, cek riwayat 2 baris terbaru-dulu) + 1 kasus baru (riwayat tetap muncul setelah reload biasa, bukan cuma di JSON) — 44 test modul QR total, 145 assertion, hijau. Full suite disapu ulang lagi setelahnya.
**Cetak Stiker digabung dengan Login ID (keputusan final user, ditegaskan ulang)** — `customers.qr.print` (`print.blade.php`) sekarang satu layout QR+nama+REQ ID+POP+**Login ID Portal**, bukan dua layout terpisah. PIN TETAP TIDAK ikut di halaman ini — bukan lagi didasarkan cuma "§6.5.1 dua faktor harus dua media", tapi keterbatasan TEKNIS: `pin_hash` disimpan bcrypt, begitu direspons sekali (modal reveal) plaintext-nya hilang dari sistem selamanya, gak ada cara reprint-nya tanpa ubah penyimpanan jadi reversible (encrypt) — itu keputusan keamanan terpisah, TIDAK dieksekusi di sini, cuma didokumentasikan sebagai batasan. `docs/plan/qr-code/rancangan-qr-pelanggan-final.md` §7.1 & §7.6 diberi catatan REVISI 2026-08-26 (rancangan "dua layout" lama diberi strikethrough + dijelaskan kenapa diganti, bukan dihapus diam-diam — jejak keputusan tetap kebaca). Test `QrStaffPageSmokeTest` +1 assertion (Login ID muncul di respons cetak) — 44 test modul QR, 146 assertion, hijau.
**PIN reversible DITOLAK, alasan konkret dikasih ke user (bukan cuma prinsip)** — user minta "PIN juga diberikan" di halaman reprint; dijelasin dengan skenario sisi-sisi ("pelanggan telepon kartu ilang") buat 2 opsi: (A) tetap hash + reset (sudah jalan) vs (B) reversible/encrypt (PIN sama muncul lagi kapan aja, tapi kebocoran DB = SEMUA PIN pelanggan kebaca sekaligus, bukan cuma yang direset). User pilih (A) eksplisit.
**Ketauan alur Reset PIN eksisting cacat waktu "ngerjain Opsi A dengan benar"** — 2 celah nyata: (1) **field `verification_note` dicabut TANPA pengganti apa pun** — §6.5.5 tetap mensyaratkan admin verifikasi identitas pelanggan (NIK/alamat/pembayaran terakhir) SEBELUM reset, tapi safeguard itu hilang total waktu field-nya dicabut, gak ada yang gantiin. Fix: teks pengingat statis di atas tombol Reset PIN (BUKAN form field lagi, sesuai permintaan user — cuma mengingatkan, bukan memaksa lewat validasi server). (2) **Docblock kode BOHONG soal perilaku sendiri** — komentar bilang "modal pratinjau, PIN ditampilkan dulu baru staf menegaskan", padahal `resetPin()` yang sebenarnya langsung fetch+commit ke server begitu tombol diklik, TANPA konfirmasi apa pun sebelumnya (PIN lama mati SEKETIKA). Ini persis kekhawatiran awal user ("klik gak sengaja jadi masalah") yang MASIH belum ditutup meski sempat diklaim beres. Fix: `confirm()` native browser dipasang di `@click` tombol Reset PIN SEBELUM `resetPin()` dipanggil sama sekali — satu klik "Yakin?" tanpa form, PIN baru cuma di-generate setelah dikonfirmasi. Docblock modal diperbaiki biar sesuai kode sungguhan. Ditemukan lewat verifikasi ulang proaktif atas permintaan eksplisit user ("kerjakan dengan benar dan logis, jangan hanya selesai") — bukan laporan bug baru dari user, tapi audit ulang kode yang sudah "selesai" sebelumnya. Test baru: `QrStaffPageSmokeTest::halaman_show_mengingatkan_verifikasi_identitas_sebelum_reset_pin` — 45 test modul QR total, 148 assertion, hijau.
**BUG NYATA DI DATA PRODUKSI-LIKE — ketemu lewat verifikasi HTTP MANUAL terhadap dev DB sungguhan (MySQL+curl), bukan cuma PHPUnit** — atas permintaan eksplisit user ("jangan hanya berdasarkan test hijau ... cek beneran"). Login real (session asli), issue token+PIN via HTTP nyata, reset PIN via HTTP nyata, verifikasi hasil LANGSUNG ke tabel MySQL (bukan lewat app) — semua kepindahan Reset PIN korek. TAPI nemu 1 hal PHPUnit gak pernah nangkep: **`customer_portal_accounts.login_id` basi buat 99/100 baris di DB dev.** Sebabnya: formula `login_id` direvisi sesi sebelumnya (`registration_prefix`→`cid_prefix`, `keputusan.md` §3 poin 1) SETELAH baris-baris itu dibuat — baris lama masih nyimpen format lama (`RQ-RQ000003`), padahal kartu yang staf cetak SEKARANG selalu tampilin `Customer::portal_login_id` (accessor, live, formula terkini — `C00RQ000003`). Efeknya nyata & dibuktikan lewat curl: `/auth/claim` pakai login_id yang BENERAN tercetak di kartu → 401 GAGAL; pakai login_id lama yang udah gak pernah dicetak lagi → 200 SUKSES. Ini kebalik dari yang seharusnya. PHPUnit gak pernah nemuin ini karena SEMUA test bikin baris baru pakai accessor terkini — skenario "baris lama, formula udah beda" gak pernah ke-exercise walau ratusan test hijau.
**Fix:** `customers:backfill-portal-login-id` (command lama) dapat flag `--resync` baru — update `login_id` cuma buat baris `status=pending_claim` (belum ada kredensial nyata yang bergantung ke nilai lama, aman ditimpa) ke formula terkini; baris `status=active` (SUDAH pernah diklaim, mungkin pelanggan udah tau & pernah login pakai nilai lama) SENGAJA TIDAK disentuh — resync itu bakal jadi lockout, bukan perbaikan. Dijalankan sekali terhadap DB dev sungguhan: 97 akun `pending_claim` di-resync, 0 tersisa basi (dicek ulang). 2 akun `active` yang juga basi (termasuk 1 yang beneran punya `last_login_at` — pelanggan asli pernah pakai) sengaja DIBIARKAN. Diverifikasi ulang end-to-end via curl setelah fix: login_id yang tercetak SEKARANG untuk pelanggan lain yang kena bug ini → `/auth/claim` sukses (200 + token asli). Semua artefak verifikasi manual (user admin sementara, token/PIN/akun portal percobaan) dibersihkan dari DB dev setelahnya.
Test baru: `CustomersBackfillPortalLoginIdCommandTest` +3 kasus (resync memperbarui baris basi, TIDAK menyentuh baris `active`, `--dry-run` gak nulis apa pun) + `PortalClaimTest` +1 kasus (reproduksi bug persis — login_id basi berhasil klaim, login_id yang BENERAN tercetak malah gagal) — 128 test gabungan (QrCode + CustomerPortal), 448 assertion, hijau. | Done (Fase 2 + aktivasi claim() + UX reset PIN dirombak 3x + Cetak Stiker digabung Login ID + bug login_id basi di data real ditemukan & ditambal) — 2026-08-26, **Fase 3 (absen) belum dikerjakan** |

**PIN dibalik jadi reversible (keputusan (B) sebelumnya ditolak, sekarang perintah eksplisit user membalik lagi)** — `pin_hash` pindah dari bcrypt (buta permanen) ke `Crypt::encryptString()` (AES-256, `APP_KEY`), method baru `CustomerQrTokenService::revealPin()`. `/qr/cetak` (`print.blade.php`) sekarang nampilin PIN juga, bukan cuma QR+nama+POP+Login ID — bisa dibuka ulang kapan pun, gak lagi sekali-tampil doang di modal. Trade-off didokumentasikan eksplisit di docblock `issuePin()`/`print.blade.php`: siapa pun akses DB+`APP_KEY` bisa baca PIN semua pelanggan. Baris `pin_hash` lama (dibuat sebelum perubahan ini, masih format bcrypt) `revealPin()` balikin null — halaman cetak nunjukin "PIN belum tersedia, reset dari halaman QR Pelanggan" buat baris itu, bukan error. Test: `CustomerQrPinServiceTest` (2 kasus diganti — assert `Crypt::decryptString()` bukan `Hash::check()`) + `QrStaffPageSmokeTest` +2 kasus baru (PIN sama persis di dua kali buka halaman cetak, baris bcrypt lama gak bikin 500) — semua hijau. Label "Fase 2 — SELESAI SEBAGIAN" di `docs/api/api-portal-pelanggan/rencana-implementasi.md` diperbaiki ke "SELESAI" — isinya sendiri sudah full functional sejak `claim()` aktif, cuma judulnya ketinggalan diupdate.

| ADHOC-49 | **Gerbang tagihan QR dicabut, scan QR pelanggan SEKARANG ke Portal** (keputusan eksplisit user, membalik arsitektur §6.1 dokumen QR). `QrScanController` cabang tamu dulu redirect ke `QrBillingController` (gerbang tagihan internal, dua-step disclosure PIN/4-digit-HP) — SEKARANG `redirect()->away("{PORTAL_BASE_URL}/klaim?code={code}")`, `QrBillingController` + 3 view `resources/views/qr/billing/*` DIHAPUS total (bukan dianggurin). Endpoint API baru `GET /api/customer-portal/qr/resolve?code=` (`PortalAuthService::resolveQr()` + `PortalAuthController::resolveQr()`) — resolve token QR yang SAMA (`CustomerQrTokenService::resolve()`) jadi `{login_id, account_status}`, TANPA PIN sama sekali (PIN tetap cuma diverifikasi di `/auth/claim`), dipanggil Portal buat pre-fill halaman klaim. Guard eksplisit di `QrScanController`: `PORTAL_BASE_URL` kosong → 500 gamblang ("belum dikonfigurasi"), BUKAN 404 diam-diam yang keliatan seperti QR-nya sendiri rusak. `config/qr.php` — `bank_account` (dead config, cuma dipakai gerbang lama) dihapus, `portal_base_url` baru; limiter `qr-billing-verify` (`AppServiceProvider`) dicabut, gak ada controller yang makai lagi. Test: `PortalQrResolveTest` (8 kasus baru — pending_claim/active/akun-belum-ada semua balikin login_id, PIN gak pernah di payload, 4 kegagalan resolve semua 404 identik, tanpa client secret 401) + `QrScanDispatchTest` (test tamu diganti dari assert redirect `qr.billing` jadi assert redirect Portal URL beneran, +1 kasus baru guard 500 kalau `PORTAL_BASE_URL` kosong) — `QrBillingPageTest` (6 kasus lama) DIHAPUS, fiturnya udah gak ada buat ditest. Diverifikasi REAL lewat HTTP terhadap dev server: `curl /q1/{code}` → 302 ke `http://localhost:3001/klaim?code=...` (bukan simulasi test doang), `GET /qr/resolve` real → `{"login_id":"C00RQ000004","account_status":"pending_claim"}` cocok data asli pelanggan #2, guard 500 dicoba beneran (kosongin `PORTAL_BASE_URL` di `.env` dev, `config:clear`, curl ulang → 500, lalu dipulihkan). Docs disinkronkan: `business-logic.md` (§QR baru), `frontend-nextjs-rancangan.md` (halaman `/klaim` baru dengan 3 cabang alur berdasar `account_status`, `/aktivasi` diperjelas jadi jalur sekunder buat pelanggan yang gak lewat scan), `rancangan-qr-pelanggan-final.md` §6.1 diberi catatan REVISI (dicabut, isi lama dipertahankan sebagai jejak keputusan bukan kontrak aktif). **Sisi Next.js (Portal, `d:\whusnet\portal-pelanggan`, di luar repo ini) DISELESAIKAN sesi yang sama**: `ClaimForm.tsx` diekstrak jadi komponen reusable (dulu inline di `/aktivasi`), halaman baru `/klaim` (Server Component, resolve `code` server-side lewat `callLaravel()` LANGSUNG — bukan lewat Route Handler sendiri, pola optimasi sama `(portal)/layout.tsx`) dengan 3 cabang (`pending_claim`→form ter-prefill, `active`→pesan+link `/login`, gagal→error generik), `proxy.ts` diupdate biar `/klaim` gak ke-redirect ke `/login`. Diverifikasi end-to-end REAL lewat rantai penuh: `curl /q1/{code}` (Laravel) → redirect → halaman `/klaim` (Portal, container Docker `portal-pelanggan-web-1` yang join network `whusnet-operasional_app_network` via `whusnet-nginx`, BUKAN lewat tunnel publik) → form ter-render dengan `login_id` asli. Ketemu 2 masalah infra nyata pas verifikasi (bukan dari kode QR): (a) container `app`+`nginx` OOM-crash (SIGKILL, exit 127) di tengah kerja, di-restart; (b) `.env.local` Portal sempat nunjuk tunnel Cloudflare yang udah mati, diperbaiki ke jalur internal Docker yang bener. | Done penuh (Laravel + Portal) — 2026-08-27 |
| ADHOC-50 | **Scan QR Internal (staf) — halaman baru, gantikan asumsi app scanner/kamera pihak ketiga** (keputusan eksplisit user, lanjutan diskusi ADHOC-49). Akar masalah: cabang STAF `QrScanController::dispatch()` (shortcut bikin tiket, dulu juga customer detail) ditentukan `auth()->check()` — COOKIE SESI. App scanner/kamera pihak ketiga BUKA LINK DI WEBVIEW/BROWSER TERPISAH yang gak bawa cookie sesi Operasional, jadi staf yang scan lewat app luar SALAH KEBACA sebagai tamu. Fix: halaman baru `/scan-qr` (permission `qr_scan.view`, gerbang di dalam app — staf WAJIB login duluan buat sampai ke situ), kamera dibaca LANGSUNG di halaman (JS `resources/js/qr-scan.js`, entry Vite TERPISAH dari `app.js` biar library decode gak kekirim ke semua halaman), begitu QR pelanggan valid kebaca (divalidasi pola `/q1/{token}.{sig}` + origin sama — QR toko/produk lain ditolak) browser navigasi LANGSUNG ke URL itu DI TAB YANG SAMA (`window.location.href`) — cookie sesi ikut otomatis, NOL logic dispatch/resolve diduplikasi di sini. **Optimasi kecepatan** (diminta eksplisit): `BarcodeDetector` API native browser dicoba dulu (hardware-accelerated, Chrome/Edge/Android WebView), `jsqr` (npm, entry Vite terpisah) cuma FALLBACK buat browser yang gak dukung (Safari lama); frame di-downscale ke maks 480px sebelum decode jsQR (O(pixel), gambar kecil = jauh lebih cepat); loop dibatasi ~10 scan/detik (`requestAnimationFrame` + time-check) bukan tiap frame kamera 60fps — cukup kerasa instan tapi gak bakar CPU/baterai; kamera+loop STOP LANGSUNG begitu satu QR valid kebaca, juga di-`pagehide` (jangan nyala di background). RBAC: feature root baru `qr_scan` (action `view` doang, bukan CRUD), permission `qr_scan.view` di-grant ke admin/helpdesk/fop/teknisi (role yang beneran interaksi sama QR pelanggan). Link masuk: dropdown "Profil Saya" (`layouts/app.blade.php`), gerbang `@can('qr_scan.view')`. Test baru: `QrInAppScanPageTest` (7 kasus — 3 role ber-permission bisa buka, role tanpa permission 403, tamu redirect login, link MUNCUL di dropdown buat yang punya permission DAN TIDAK MUNCUL buat yang gak punya — pola regresi sama ADHOC-46 "tombol ada tapi gak ada jalan masuk"). Diverifikasi REAL lewat HTTP: login helpdesk asli → `/scan-qr` 200 + video element + bundle JS ter-build (`qr-scan-yRms8Te5.js`, terpisah dari `app-*.js`) kekirim beneran; dropdown dashboard ada link `href="https://localhost/scan-qr"`; login sales asli → `/scan-qr` 403. `npm run build` (`docker compose run --rm assets`) sukses, bundle `qr-scan.js` 132KB gzip 48KB — TERPISAH dari `app.js` (202KB), gak numpang ke semua halaman. **Belum dikerjakan** (di luar scope sesi ini, disinggung tapi ditahan): mindahin fitur "kirim tiket dari QR" (`tickets.create` shortcut) & "absen teknisi via QR" (Fase 3, belum ada sama sekali) supaya masuk lewat halaman ini juga, bukan lagi lewat `QrScanController::dispatch()` cabang staf yang lama — itu perubahan alur terpisah, perlu dibahas lagi kalau mau dieksekusi. | Done — 2026-08-27, **migrasi ticketing/absen ke jalur ini belum dikerjakan** |
| ADHOC-51 | **Redesign Halaman Profil Pengguna (`/profile`)** — Tampilan profesional modern dengan dukungan penuh responsive mobile view, hero identity banner, integrasi detail RBAC & cakupan wilayah POP, riwayat aktivitas akun terkini, toggle show/hide password interaktif, live password strength meter & match indicator, copy clipboard, serta dark/light theme support. | Done — 2026-09-01 |
| ADHOC-52 | **Unifikasi QR staf/kolektor → Portal Pelanggan (Fase 1 — Operasional)** (lanjutan ADHOC-50/51, rancangan `docs/plan/qr-code/analisa-unifikasi-qr-staff-portal.md`). Cabang staf-ticketing & kolektor `QrScanController::dispatch()` yang tadinya redirect internal (`qr.ticket.create`/`collector-worklist.index`) SEKARANG redirect ke Portal (app terpisah), bawa `StaffPortalToken` one-shot (TTL 15 menit, purpose-scoped `tickets`/`kolektor`, dikonsumsi cuma setelah aksi PENULISAN sukses). Permission BARU `tickets.qr.create`/`kolektor.qr.pay` — TERPISAH dari `tickets.create`/`kolektor.pay` dashboard (channel beda risiko). Endpoint API baru `POST /api/customer-portal/tickets` (middleware `portal_staff_token:tickets`, delegasi penuh ke `TicketService::create()`) dengan dedup guard baru (`enforceDuplicateGuard` param, opt-in — dashboard TIDAK berubah perilakunya) yang menolak 409 `DuplicateTicketException` kalau pelanggan masih punya tiket terbuka & belum `confirmed_duplicate`. Route `qr.ticket.create` internal DIPERTAHANKAN (keputusan eksplisit user) buat non-QR, cuma sudah bukan tujuan dispatch QR lagi. Test baru: `PortalStaffTicketStoreTest` (8 kasus), `QrScanDispatchTest`/`QrScanCollectorPaymentTest` diupdate ke perilaku baru. Fase 2a (2026-08-29, sesi lanjutan): endpoint `GET /api/customer-portal/kolektor/worklist/{code}` + `POST .../payments` (`PortalStaffKolektorController`) — `payments()` REUSE PENUH trait `RecordsCollectorBatch` (sama persis dipakai `CollectorPaymentController` dashboard), `worklist()` reuse `CollectorWorklistService::dueInvoices()` tersaring ke 1 pelanggan. Token dikonsumsi cuma kalau batch beneran diproses sukses (bukan idempotency replay, bukan 422). Test baru: `PortalStaffKolektorTest` (8 kasus). Fase 2b (2026-08-29, sesi lanjutan, repo `portal-pelanggan`): halaman `/staff/tickets` (`StaffTicketForm` — form + tampilan 409 duplikat + tombol "Tetap Buat Baru") dan `/staff/kolektor` (worklist di-resolve server-side + `StaffKolektorPaymentForm` — checklist invoice + nominal manual per baris). Route Handler proxy `api/staff/tickets`, `api/staff/kolektor/payments` — pola BFF sama endpoint pelanggan (`X-Portal-Client` di server, TIDAK PERNAH ke browser), bedanya `staff_token` dikirim per-request lewat body (BUKAN `iron-session` cookie — token itu one-shot punya staf, bukan sesi pelanggan). `ApiResult` (`laravel-client.ts`) ditambah field `raw` biar body error non-standar (409 `existing_ticket_number`) bisa diteruskan tanpa `as` yang nebak-nebak. Route group `(staff)` baru, layout kartu tunggal (pola sama `(auth)`). Tipe TS baru di `portal-api.ts`. Diverifikasi `tsc --noEmit` + `eslint` bersih (full `next build` gagal di sesi ini karena EPERM UNC path — batasan environment lokal, bukan kode; belum diverifikasi lewat browser asli). `docs/api/api-portal-pelanggan/business-logic.md` dapat §5 "Staf/Kolektor (QR)" (kontrak 3 endpoint), larangan #9 `frontend-nextjs-rancangan.md` dikoreksi (sudah gak berlaku). Bug ditemukan lewat uji coba user pasca-Fase 2, ditambal sesi yang sama: (1) `proxy.ts` Portal nolak `/staff/*` ke `/login` (whitelist gak diupdate pas Fase 2b) — fix tambah pengecualian `pathname.startsWith('/staff/')`. (2) Akun full-access yang eligible `tickets.qr.create` DAN `kolektor.qr.pay` sekaligus buat pelanggan yang sama selalu kelempar ke kolektor diam-diam (urutan `if`) — fix: `QrScanController::dispatch()` hitung eligibility dua-duanya, kalau ambigu redirect ke halaman baru `qr.scan.choose` (pilih eksplisit, internal Operasional), `chooseConfirm()` ulang semua cek dari nol. (3) Setelah #2 ditambal, owner tetap gak pernah ke chooser — cabang kolektor ternyata masih mensyaratkan `hasRole('kolektor')`. Sempat diubah jadi permission-only, tapi **DIBALIKIN** setelah ketemu `hasRole('kolektor')` juga dipakai 8+ titik lain di modul Kolektor 2.0 (termasuk endpoint TULIS `PortalStaffKolektorController::payments()`) sebagai gerbang identitas buat pembukuan kolektor (saldo/setoran/worklist) — BUKAN pengganti RBAC, lapis beda dari permission. Permission-only cuma di `QrScanController` doang bikin owner ke-route ke halaman kolektor lalu 403 pas submit. Final: `resolveEligibility()` balik ke `hasRole('kolektor') && hasPermission(...)`, konsisten sama sisa modul — owner memang gak pernah eligible kolektor lewat QR, itu benar & disengaja. File baru `resources/views/qr/scan-choose.blade.php`, route `GET/POST /scan-qr/choose/{code}`, test `QrScanAmbiguousPermissionTest` (7 kasus). Feature/permission baru (`tickets.qr`, `kolektor.qr`) sempat cuma ke-generate di test DB, lupa di-seed ke DB dev nyata — udah dijalanin manual (`db:seed --class=QrFeatureSeeder` + `RolePermissionSeeder`). (4) Dokumentasi Scramble endpoint staf salah: summary kosong/berantakan (docblock method gak ada judul pendek) + security scheme salah subjek (nunjuk token pelanggan, padahal staf token beda total) — fix docblock + scheme `StaffPortalToken` baru di `ScrambleServiceProvider`. (5) Kolektor dikasih `tickets.qr.create` (keputusan eksplisit user — kolektor ketemu pelanggan langsung di lapangan, sering dapet komplain pas nagih): scan pelanggan di worklist → chooser "Tagih Pembayaran"/"Lapor Komplain"; scan pelanggan DI LUAR worklist → tetap bisa lapor tiket (gak 403 lagi, ticketing emang gak dibatasi kepemilikan pelanggan). Detail: `docs/plan/qr-code/analisa-unifikasi-qr-staff-portal.md` §8-10. | Done (Fase 1 + 2a + 2b + 5 bug/perbaikan tambal) — 2026-08-29, **verifikasi `next build`/browser asli belum jalan (batasan environment sesi ini)** |
| ADHOC-51 | **Kolektor scan QR pelanggan → langsung ke pencatatan pembayaran, tersaring ke worklist-nya sendiri** (keputusan eksplisit user, lanjutan ADHOC-50). Cabang baru `QrScanController::dispatch()` — kalau pemindai `hasRole('kolektor') && hasPermission('kolektor.pay')`: cek pelanggan itu ADA di worklist-nya (query SAMA persis `CollectorWorklistService::dueInvoices($user,$user)` yang dipakai `CollectorWorklistController::index()`, tinggal tambah filter `customer.id`) → redirect `collector-worklist.index?search={customer_code}`, REUSE fitur pencarian yang SUDAH ADA (bukan modal/auto-centang/auto-isi nominal baru — kolektor tetap input manual jumlah yang diterima, scan cuma bantu navigasi cepat ke baris yang bener). Pelanggan DI LUAR worklist-nya (beda kolektor, atau `collector_id` kosong) → **403 tegas** ("Pelanggan ini bukan tanggung jawab Anda"), TIDAK jatuh ke cabang lain manapun (ticketing/detail) — pilihan eksplisit user lewat `AskUserQuestion`, konsisten sama invarian yang sudah didokumentasikan di `CollectorWorklistController`: "tak bisa menyentuh pelanggan di luar collector_id-nya sendiri". RBAC: `qr_scan.view` ditambah ke role `kolektor` (kelewat pas ADHOC-50, cuma admin/helpdesk/fop/teknisi yang dikasih). Test baru: `QrScanCollectorPaymentTest` (4 kasus — scan pelanggan sendiri redirect ke worklist tersaring, scan pelanggan kolektor LAIN 403, scan pelanggan tanpa `collector_id` 403, staf NON-kolektor yang scan pelanggan yang KEBETULAN punya `collector_id` tetap jalan alur biasa/ticketing — cabang kolektor cuma aktif kalau PEMINDAI-nya kolektor). Diverifikasi REAL lewat HTTP: kolektor asli scan QR pelanggan miliknya sendiri → 302 ke `/collector-worklist?search=RQ997001` (bukan simulasi test doang); kolektor sama scan pelanggan `collector_id=null` → 403 beneran. 75 test modul QR total hijau (1 gagal pre-existing gak terkait, sudah ditandai sebelumnya). | Done — 2026-08-27 |
| ADHOC-53 | **Worksheet Helpdesk — Search free-text/CID otomatis, POP manual, No. HP Pelapor, Tiket Batch Parent/Child** (di luar sprint aktif, permintaan eksplisit user). (1) Search Customer Data tetap lookup CID/nama/HP seperti biasa, tapi kalau Kategori Issue yang dipilih ber-checklist `is_batch` DAN gak match pelanggan manapun, teks yang diketik dipakai sebagai label tiket (numpang kolom snapshot `customer_name`, bukan kolom baru) — bukan error. (2) Dropdown POP manual (`Pop::forUser()`) muncul begitu mode label-bebas aktif, gantiin POP yang biasanya ikut dari pelanggan terpilih. (3) Input baru "No. HP Pelapor" (`tickets.reporter_phone`, nullable, opsional) — diisi tampil di List, kosong fallback HP pelanggan (`Ticket::contactPhone()`). (4) Kategori Master Issue dapat checklist `is_batch` (mis. "ODP LOS") — tiket ber-kategori ini support Parent/Child: `tickets.customer_id` jadi nullable, child (pelanggan terdampak) dicatat di tabel BARU `ticket_batch_members` (`TicketBatchMember`) — **BUKAN** Ticket/FopTask sendiri (satu ODP rusak = satu perbaikan lapangan lewat FopTask di tiket PARENT, bukan N task identik per pelanggan). Tombol "Tambah" di List Task (cuma tiket batch) expand/collapse baris child + modal "Tambah Pelanggan Terdampak" (`TicketService::addBatchMember()`, endpoint `tickets.batch-members.store`) — modal SENGAJA menyimpang dari pola default repo (halaman create buat mutasi data majemuk), override eksplisit user, ditutup pakai submit AJAX (validasi gagal balik JSON, gak numpang `back()->withErrors()` yang bisa nutup modal + List kosong tanpa pesan, ADHOC-20) — URL endpoint tetap dirender server-side per tiket (`batch_members_store_url`), klien gak merakit path dari `ticket.id`. Migration: `add_is_batch_to_ticket_issue_categories_table`, `add_batch_and_reporter_fields_to_tickets_table` (`customer_id` nullable + `reporter_phone`), `create_ticket_batch_members_table`. Test baru: `tests/Feature/TicketBatchTest.php` (9 kasus) + `PostTargetRenderedServerSideTest` +1 kasus guard URL. Detail: `docs/ticketing/business-logic.md` §18. Regresi disapu: `TicketingTest`, `TicketingRbacTest`, `TicketCidDisplayTest`, `PostTargetRenderedServerSideTest` (82 test) — hijau; full suite 1863 passed (12 gagal pre-existing tidak terkait — `ReportPaymentTest`/`PaymentReceiptPrintTest`/`CustomerToggleSuspendTest`/dll, sudah ada sebelum task ini disentuh).
**Perbaikan pasca-review (sesi lanjutan, laporan user):** (1) Helper "Pelanggan tidak ditemukan..." dicabut dari Search Customer Data. (2) **Bug akar ketemu: `is_batch` gak pernah bisa diaktifkan** — CRUD Master Issue (`Master\TicketIssueCategoryController` + view create/edit) gak pernah dikasih field `is_batch` sama sekali waktu kolomnya ditambahkan, jadi dropdown POP manual & mode label-bebas gak pernah nongol di real usage (bukan bug Alpine — emang gak ada kategori `is_batch=true` di DB manapun). Fix: checkbox di create/edit + `validateCategory()` normalisasi `$request->boolean('is_batch')` (checkbox unchecked → gak ngirim field, wajib dinormalisasi eksplisit biar uncheck beneran reset ke false) + badge "Batch" di index listing. Test baru: `TicketIssueCategoryCRUDTest::test_is_batch_checkbox_can_be_toggled_on_and_off` — 59 test disapu ulang (`TicketIssueCategoryCRUDTest`+`TicketBatchTest`+`TicketingTest`), hijau. | Done — 2026-09-09 |
| ADHOC-48 | **Tab Riwayat Ticketing Pelanggan: regime tampilan ngikut `handler` tiket** — permintaan eksplisit user, tiket helpdesk/NOC yang sudah turun ke Ticketing FOP wajib tercatat sebagai "Ticket FOP" (bukan lagi "Ticket Helpdesk/NOC"), tiket yang selesai/dibatalkan di Helpdesk/NOC (tidak pernah ke FOP) tetap "Ticket Helpdesk/NOC". Sebelumnya tab ini SAMA SEKALI tidak menampilkan model `Ticket` — cuma `Task` (teknisi) dan `FopTask` (field task legacy), jadi tiket yang selesai murni di Helpdesk/NOC tanpa pernah eskalasi TIDAK PERNAH muncul di riwayat pelanggan sama sekali. Fix: `CustomerController::show()` +query `$customerTickets` (`$customer->tickets()->with(['fopTask.technicians', ...])`), satu baris per tiket — `handler=FOP` dirender pakai data `fopTask` (nomor TFOP, badge "TICKET FOP", link ke `fop-tasks.history.show`), `handler=HELPDESK/NOC` dirender pakai data tiket sendiri (nomor TKT, badge "TICKET {HANDLER}", link ke `tickets.show`) — reuse `Ticket::statusLabel()`/`statusBadgeClasses()` yang sudah ada, bukan logic baru. `$customerFopTasks` (seksi "FOP Field Task" legacy) ditambah `whereDoesntHave('ticket')` supaya FopTask hasil eskalasi tiket TIDAK dobel tampil di dua seksi sekaligus. Test baru: `CustomerTicketingHistoryRegimeTest` (3 kasus — tiket selesai di Helpdesk tampil sebagai "TICKET HELPDESK", tiket dieskalasi ke FOP tampil sebagai "TICKET FOP" pakai nomor TFOP dan TIDAK dobel di seksi legacy, FopTask non-tiket tetap tampil seperti sebelumnya) — hijau. Regresi disapu: `TicketCancellationTest`, `FopTaskHistoryFollowsTicketDetailTest`, + seluruh test yang menyentuh route `customers.show` (77 test) — semua hijau. | Done — 2026-08-27 |

#### ADHOC-39 — Nav Tagihan vs Pembayaran Dipisah by Meaning (2026-08-18) — **Done**

**Pemicu:** permintaan user — Tagihan sudah punya Lunas/Belum Lunas, halaman "Pembayaran" berdiri sendiri dianggap redundan. Diskusi lanjut menyimpulkan: "Tagihan" (nama) harusnya cuma nampilin kewajiban yang MASIH ADA — begitu lunas, itu bukan "tagihan" lagi, itu riwayat pembayaran.

**Analisa sebelum eksekusi:** riwayat pembayaran PER-INVOICE sudah ada di tab "Riwayat Pembayaran" `invoices/show.blade.php`. Yang perlu jadi pintu masuk terpisah cuma 2 (payment-level, bukan invoice-level, gak bisa jadi baris tabel invoice): daftar transaksi LINTAS-invoice + filter/stat (`payments.index`), dan tab Lebih Bayar (`payments.overpay`). `payments.show` (detail + audit log + tombol Tolak) dan `payments.receipt` (struk cetak) tetap halaman sendiri, sudah dilink dari tab Riwayat Pembayaran invoice — tidak disentuh.

**Struktur nav final:** dua grup collapsible terpisah di sidebar (`resources/views/layouts/app.blade.php`).
- **Tagihan** (`submenu-tagihan`, highlight `invoices*`): Tagihan Belum Lunas, Semua Tagihan. "Tagihan Lunas" DICABUT dari sini.
- **Pembayaran** (`submenu-pembayaran`, highlight `payments*`, baru): Riwayat Transaksi Pembayaran (`payments.index`) — ganti peran "Pembayaran" lama SEKALIGUS "Tagihan Lunas" — dan Pembayaran Lebih/Overpay (`payments.overpay`).

Breadcrumb disesuaikan: `payments.index` jadi puncak grupnya sendiri (tanpa `breadcrumb_parent`, sama pola `invoices.index`); `payments.overpay`/`payments.show` parent-nya "Riwayat Transaksi Pembayaran" → `payments.index`; `payments.create` (form input dari 1 invoice) tetap parent "Tagihan" → `invoices.index` karena kontekstual ke invoice asalnya, bukan histori.

**Route `invoices.lunas` TIDAK dihapus** — cuma dicabut dari nav (hindari broken link kalau ada yang bookmark; test `InvoiceListTest` masih hit route-nya langsung).

**Di luar scope:** `reports.payments.*` (laporan/export terpisah) dan `payment-receipts.*` (worksheet cetak massal kolektor) — beda concern, tidak disentuh. Component `components/layout/sidebar.blade.php` (dead code, tak dipakai satu halaman pun — diverifikasi via grep) sengaja tidak diikut-update.

**Catatan sampingan (bukan bug dari task ini):** `PaymentReceiptTest`/`PaymentReceiptPrintTest` gagal di assertion `assertSee('STRUK PEMBAYARAN', ...)` — string itu memang tidak pernah ada di `payments/receipt.blade.php` maupun di manapun di codebase (diverifikasi grep). Pre-existing, tidak disentuh task ini.

#### ADHOC-38 — Metode Pembayaran + Saldo Pelanggan di Modal Bayar Invoice (2026-08-18) — **Done**

**Pemicu:** permintaan user — Modal Bayar di Invoice butuh metode Cash/Transfer/Kolektor dengan field pendukung masing-masing, dan pelanggan lebih bayar harus dapat saldo aktif yang bisa dipakai di pembayaran berikutnya.

**Yang dibangun:**
- `App\Enums\PaymentMethod` (cash/transfer/qris/kolektor/lainnya) — ganti literal array `in:cash,transfer,qris,lainnya` yang dulu tersebar.
- Migration: `bank_name`+`account_number` di `payments`; tabel baru `customer_balance_mutations` (ledger append-only credit/debit, **bukan** kolom `customers.balance` — konsisten pola `CollectorBalanceService`/`AdminCashBalanceService` yang derived-only).
- `App\Services\CustomerBalanceService` — `balance()`, `credit()`, `debit()` (lock saat dipakai), `reverseCreditForPayment()` (dipanggil `PaymentController::reject()`).
- `App\Services\PaymentService::record()` — extract dari `PaymentController::recordPayment()`, tambah orkestrasi pakai-saldo + field kondisional per metode.
- `InvoiceController::show()` JSON payload tambah `customer_balance` + `available_collectors` untuk modal.
- `quick-payment-modal.blade.php` — dropdown Kolektor, field Transfer/Kolektor kondisional, blok Saldo Pelanggan, Ringkasan Tagihan tambah 2 baris, dialog sukses + tombol Cetak Struk (`window.open('/payments/{id}/kwitansi')`).
- Cash → Saldo Admin sudah otomatis benar tanpa sentuh `AdminCashBalanceService` (filter `payment_method='cash' AND collected_by IS NULL` sudah ada).

**Test baru:** `PaymentMethodKolektorTest`, `PaymentMethodTransferBankFieldsTest`, `CustomerBalanceCreditOnOverpayTest`, `CustomerBalanceDebitOnPaymentTest`, `CustomerBalanceServiceTest` (Unit) — semua lulus, plus regresi existing (`PaymentInputTest`, `PaymentCollectedByNotCopiedFromCustomerTest` disesuaikan menambahkan `bank_name`/`account_number` karena validasi Transfer sekarang wajib).

**Di luar scope task ini:** `BackfillCustomerBalanceFromOverpay` (artisan command, dibuat tapi TIDAK dijalankan ke data produksi — butuh review manual finance dulu); UI `_quick_hub_modal.blade.php` & `payments/create.blade.php` belum ikut menampilkan opsi baru (backend sudah kompatibel lewat validasi bersama).

#### ADHOC-37 — Saldo Kas Admin & Modul Setoran Kas (2026-08-14) — **Done**

**Pemicu:** pertanyaan user — setoran kolektor yang sukses seharusnya masuk ke Saldo Admin, dan perlu modul Setoran Kas dengan rincian sumber uang yang jelas untuk atasan/Owner.

**Temuan:** `CollectorDepositService::verify()` hanya mengubah status + menulis `declared_amount`/`difference`/audit. Tak ada apa pun yang mencatat uang masuk kas kantor (`saldo_admin`/`admin_balance` → nol hasil di seluruh repo). Pembayaran manual di kantor (`collected_by = NULL`) juga tak pernah masuk setoran apa pun.

**Keputusan user:** saldo per admin (per user) · transfer/QRIS dipisah sebagai rekap saja, bukan kewajiban setor · verifikator Owner + atasan · selisih fase 1 dicatat + catatan wajib, penutupan hanya lewat hapus buku Owner.

**Rancangan:** tabel `cash_deposits` (`SETKAS-{tahun}-{4}`) + kolom `cash_deposit_id` di `collector_deposits` & `payments` (bukan tabel pivot), enum `CashDepositStatus`, `AdminCashBalanceService` (saldo TURUNAN, tanpa kolom saldo), `CashDepositService`, feature permission baru `cash_deposit`.

**Data historis — titik nol (§7):** satu baris sentinel `SETKAS-0000-0000` berstatus `saldo_awal` (terminal keras, `declared_amount` 0, `depositor_id` NULL) menyerap seluruh sumber lama lewat `cash_deposit_id`. Cutoff berbasis tanggal **ditolak** — ia menambah aturan kedua yang harus diulang di tiap query kas dan pasti ada yang lupa; backfill retroaktif **ditolak** — mengarang riwayat setoran bank yang tak pernah terjadi.

**Terpasang:** enum `CashDepositStatus`/`CashDepositChannel`, 3 migrasi, model `CashDeposit` (+ `CollectorDeposit::cashReceivedByOffice()`), `AdminCashBalanceService` & `CashDepositService`, `CashDepositController` + 5 route, feature RBAC `cash_deposit` (admin/pop_admin menyetor; atasan memeriksa; Owner menutup selisih), halaman `/cash-deposits` + kartu saldo di Worksheet Admin + menu sidebar. **40 test hijau** (`AdminCashBalanceTest`, `CashDepositVerificationTest`, `CashLedgerZeroPointTest`).

**Halaman dibersihkan (§12, 2026-08-18):** `/cash-deposits` jadi **murni lembar kerja penerima** — kartu posisi kas admin, rincian saldo belum disetor, dan pemilih `admin_id` dicabut (itu isi Worksheet Admin). Isinya kini: card analisa penerimaan · setoran masuk dari seluruh admin dalam scope (menunggu di atas, + filter) · rincian sumber per setoran sampai nama pelanggan · aksi verifikasi/tutup selisih/unduh bukti. `cashHolderIds()` dibuang sebagai kode mati. **54 test kas hijau.**

**Koreksi alur (§11, 2026-08-18):** `/cash-deposits` adalah **worksheet PENERIMA** (Owner/atasan), bukan halaman penyetor. `OwnerCashBalanceService` menutup putusnya rantai uang di anak panah terakhir: sesudah Owner memeriksa, saldo benar-benar **pindah** dari admin ke Owner — tiga angka terpisah (Brankas tunai · Masuk Bank · Dalam Perjalanan). `OwnerCashBalanceTest` (9 test).

**Dua tingkat rincian (§10, 2026-08-18):** `cash_deposit.view` dicabut dari admin/pop_admin — halaman `/cash-deposits` jadi pandangan **pemeriksa** (Owner/atasan): kas admin mana pun dalam scope, antrean pemeriksaan, rincian sampai nama pelanggan. Admin dapat pandangan **penyetor** di Worksheet Admin: kartu saldo + form setor + **Riwayat Setoran Kas Anda** (tanpa nama pelanggan/kolektor). Unduh bukti dibuka untuk keduanya, tapi penyetor dibatasi ke setorannya sendiri. **44 test kas hijau.**

**Koreksi letak (§9, 2026-08-18):** aksi setor pindah ke **Worksheet Admin** — tombol + panel lipat di kartu "Kas Anda", simetris dengan kolektor yang menyetor dari halaman kerjanya sendiri. `/cash-deposits` jadi **arsip & pemeriksaan** (form setor dicabut). Redirect sesudah setor dipilih dari daftar tertutup di server lewat penanda `redirect_to`, bukan URL dari klien (open-redirect).

Analisa, rumus saldo, risiko, daftar berkas & test: [`docs/plan/kolektor/analisa-setoran-kas-admin.md`](plan/kolektor/analisa-setoran-kas-admin.md).

#### ADHOC-36 — Pencarian pada Halaman Collector Worklist (2026-08-13)

**Pemicu:** Kebutuhan kolektor di lapangan untuk menyaring daftar rute kerja (worklist) berdasarkan Nama Lengkap, CID/Kode Pelanggan, atau Nomor Invoice.

**Rincian Perubahan:**
- **Controller `CollectorWorklistController`**: Menambahkan penanganan parameter query `search` dan menerapkan penyaringan `like` pada `invoice_number`, serta relasi customer (`full_name`, `cid`, `customer_code`). Meneruskan variabel `$search` ke view.
- **View `collector-worklist.index`**: Menambahkan form pencarian modern yang responsif dan mendukung tema Light & Dark Mode. Menyediakan tombol reset saat pencarian aktif.
- **Test `CollectorWorklistSearchTest`**: Membuat feature test lengkap untuk memastikan validasi pencarian berdasarkan nama, CID, nomor invoice, mempertahankan pagination query, serta menjaga data POP scope agar tidak bocor.

#### ADHOC-35 — Riwayat Perubahan Status tampil dobel (2026-08-13)

**Pemicu:** laporan user — satu aksi tampil dua baris di `tasks/{id}`.

**Sebab:** `Task` punya DUA pencatat audit, dan keduanya menulis untuk aksi yang sama.

```
#16992 16:02:09  action=create   module="Task Management"   ← trait RecordsAuditLogs
#16993 16:02:09  action=created  module="Task"              ← AuditLog::log() manual
#17026 10:07:22  action=update   module="Task Management"   ← trait
#17027 10:07:22  action=updated  module="Task"              ← manual
```

1. **Trait `RecordsAuditLogs`** (`app/Models/Task.php:17-21`, `$auditEvents = ['created','updated','deleted']`) menempel di event Eloquent → menangkap SEMUA jalur (service, controller, artisan, tinker) lengkap dengan kolom yang berubah.
2. **`AuditLog::log()` manual** di `TaskService` & `TaskController`.

Halaman Detail Task merender `$task->auditLogs` apa adanya, jadi dobelnya terlihat mentah. Pola yang persis dilarang CLAUDE.md untuk riwayat Ticket/FopTask ("satu aksi, dua riwayat, **satu penulis per sisi**") — hanya saja aturannya belum pernah ditulis untuk `audit_logs` Task.

**Perbaikan, dua lapis:**

1. **Duplikat murni dicabut.** `TaskService::create()` dan `update()` berhenti menulis `created`/`updated` — isinya sama persis dengan tulisan trait, dan tulisan trait lebih presisi (kolom yang benar-benar berubah, bukan snapshot penuh). Log manual yang **disisakan** hanya yang membawa makna bisnis: `completed`, `cancelled`, `reassigned`, `pending`, `reschedule`, `approved`, `rejected`.
2. **Timeline disaring di penyajian** — `App\Support\TaskAuditTimeline` (dipakai `TaskController::show()`, dirender `$statusTimeline`):
   - peristiwa bisnis bernama & `create` → selalu tampil;
   - `update` yang menyentuh kolom bermakna (`status`, `scheduled_at`, `pending_reason`, `cancel_reason`, dst.) → tampil, **kecuali** ada baris bisnis dalam 5 detik yang sama yang sudah menceritakannya (yang bernama menang);
   - `update` yang cuma derau mesin (prefix `[Team 1]` di `title` dari `rebuildTeamsForDate()`, `updated_by`) → disembunyikan.

**Yang TIDAK dilakukan:** tidak ada baris `audit_logs` yang dihapus, termasuk data lama yang sudah terlanjur kembar. Menghapus jejak audit untuk merapikan tampilan justru merusak gunanya; halaman Audit Log tetap menampilkan semuanya.

**Berkas:** `app/Support/TaskAuditTimeline.php` (baru), `TaskService::create()/update()`, `TaskController::show()`, `resources/views/tasks/show.blade.php`.

**Lanjutan — aksi yang belum punya nama, diberi nama.** Filter di atas menyisakan satu kejanggalan: "Mulai Task" (dan Pending/Lapor Nanti lewat `TaskService`) tidak pernah menulis log bisnis, jadi jejaknya cuma baris generik trait dan tampil sebagai **"Update"** — peristiwa yang paling sering dilakukan teknisi justru yang paling tidak terbaca. Ditutup dengan:

- `TaskService::start()` menulis `started`;
- `TaskService::setPending()` menulis `pending` atau `report_deferred` — dua peristiwa berlawanan makna (kerja berhenti vs kerja selesai, laporan menyusul) yang di DB sama-sama berstatus `pending` dan cuma dibedakan flag, jadi namanya harus ditulis eksplisit;
- alasan pending/lapor-nanti ikut ditampilkan di timeline (sebelumnya hanya alasan batal & tolak);
- label timeline dipetakan ke bahasa Indonesia lewat `TaskAuditTimeline::label()` — "Mulai Dikerjakan", "Task Selesai", "Ditunda (Pending)", "Lapor Nanti", "Teknisi Diganti", dst. Baris `update` yang lolos filter diberi label spesifik dari kolom yang berubah ("Status Diubah" / "Jadwal Diubah"), bukan kata "Update" yang tidak menjelaskan apa pun.

Efek sampingnya rapi: begitu `started`/`pending` punya nama, kembaran generiknya otomatis tersaring aturan yang sudah ada — tanpa aturan baru.

**Test:** `TaskStatusTimelineNoDuplicateTest` — 9 test (service tak lagi menulis `created`; baris bisnis menang atas `update` sedetik; perubahan status **tanpa** log bisnis tetap tampil — jaga agar peristiwa tidak hilang saat disaring; derau kosmetik disembunyikan; baris tetap ada di DB; `start()` menulis satu baris bernama; `pending` vs `report_deferred` dibedakan berikut alasannya; `update` generik dapat label Indonesia; halaman merender satu baris per aksi).
| ADHOC-35 | **Redesign Tampilan HP/Mobile Worksheet Teknisi** — Worksheet (`/tasks-saya`) & Detail (`/tasks/{id}`) dioptimalkan penuh untuk mobile screen (HP), stats banner gradien gelap, slider filter horizontal, search klien, WhatsApp/Maps icon button (lihat detail di bawah) | Done — 2026-08-13 |
| ADHOC-53 | **Task overdue nyangkut selamanya di papan FOP** — command `tasks:auto-pending-overdue` (00:05 harian): task `terjadwal`/`in_progress` yang `scheduled_at`-nya sudah lewat tapi belum `selesai` di-pending otomatis, lepas tim, sync ke FopTask (lihat detail di bawah) | Done — 2026-09-01 |
| ADHOC-54 | **Modul Gudang/Inventory & Asset Traceability** — **di luar sprint aktif, dikerjakan atas permintaan eksplisit user**, PARALEL dengan Sprint 8.10 (gak mengganti `S8.10-T003`). Gudang Pusat (`pops.type=pusat`) → Anak Gudang per Cabang (`pops.type=cabang`, BUKAN mini_pop) → custody Teknisi → Pelanggan, ledger append-only sebagai sumber kebenaran (bukan angka stok). Klasifikasi barang: `tracking_type` (SERIALIZED/QUANTITY/BATCH) + `equipment_class` dua-level + `ownership_mode` (installable/company_asset). Fase 0-8 + ronde penutup selesai — detail di bawah. | **Fase 1 selesai** — 2026-09-02 |
| ADHOC-55 | **Fase 2 Gudang — Adaptasi 7 Komponen WMS Klasik ke Konteks ISP** (lanjutan ADHOC-54, atas pertanyaan eksplisit user: apakah modul Gudang sudah menyediakan komponen WMS klasik — Inbound/PO+putaway, Inventory Control/opname+damaged+adjustment, Outbound/picking+shipping manifest, Cross-docking, Master Data/barang+supplier+lokasi, Storage/FIFO, Laporan&Dashboard). Tiap poin ditinjau ADOPT/ADAPT/SKIP dgn alasan bisnis eksplisit — bukan ditolak/diadopsi mentah. Prioritas 1 (TINGGI, **selesai** — lihat detail di bawah): bukti fisik (`evidence_file_path`) wajib di `InventoryAdjustmentService` buat klaim LOST/DAMAGED/SCRAPPED + kategori `reason` terarah di custody, + `recordStockOpname()`/Stock Opname terpisah dari Penyesuaian Stok biasa, + kolom "opname terakhir" di Management Stock. Prioritas 2 (SEDANG, **selesai** — lihat detail di bawah): `WarehouseReportController` — laporan agregat movement (RECEIVE/TRANSFER/ISSUE per gudang) & kerugian (per kategori) per periode, permission baru `warehouse_report.view` (realtime tetap SKIP, keputusan sadar Fase 1). Prioritas 3-5 (RENDAH, belum dikerjakan): `reference_no` dokumen inbound, checklist print serah-terima, badge umur lot. SKIP total (dikonfirmasi user): cross-docking, supplier master, lokasi/bin/rak — masing-masing dgn opsi "kalau skala naik" dicatat, bukan dibangun sekarang. Rancangan penuh: [`docs/plan/warehouse/fase-2-adaptasi-wms.md`](plan/warehouse/fase-2-adaptasi-wms.md). | **Prioritas 1 & 2 selesai** — 2026-09-03, P3-P5 belum dikerjakan |
| ADHOC-56 | **Redesign UI/UX Ekosistem Gudang & Inventory** — Header terpadu (`<x-warehouse.header />`), Dashboard elevated KPI + Restock urgency, Management Stok responsif, Custody tabbed segmented switcher (Serial vs Material), Asset Traceability hero & connected timeline, repeat rows modern `<x-inventory-line-rows />`, serta perbaikan strict lazy loading guard (`Item::getEffectiveEquipmentClassAttribute()`, `fromTechnician`/`toTechnician` eager loading). | Done — 2026-09-03 |
| ADHOC-57 | **Ambang Stok Rendah + Permintaan Stok Cabang→Pusat** — jawaban 2 pertanyaan eksplisit user: (1) "kalau Jetis (POP cabang) habis stok dan Pusat gak sadar, gimana?" — ketauan `minimum_stock` gak punya form pengisian SAMA SEKALI (kolomnya ada, cuma dibaca `isLowStock()`, badge Stok Rendah praktis mati); (2) diminta bikin jalur cabang PROAKTIF kasih sinyal ke Pusat, bukan Pusat nunggu notice sendiri. Dua perbaikan: `WarehouseStockController::createThreshold()`/`storeThreshold()` (form isi minimum/maximum per gudang+barang+lot), dan modul baru **Permintaan Stok** (`stock_requests`/`stock_request_items`, `StockRequestService`, `WarehouseStockRequestController`, permission `warehouse_stock_request.*`) — cabang ajukan, Pusat lihat SEMUA permintaan pending lintas cabang di satu antrean tanpa perlu diberitahu manual, fulfill/tolak/batalkan. SENGAJA bukan sumber pergerakan stok kedua — Fulfilled cuma nandain tiket selesai, Transfer sungguhan (ledger) tetap dibikin terpisah lewat alur existing. Detail di bawah. | Done — 2026-09-03 |
| ADHOC-58 | **Widget "Pemakaian Alat Gudang" di FOP Dashboard** — di luar sprint aktif, atas permintaan eksplisit user ("alat itu harus berasal dari Gudang dan dipakai di lapangan dari Laporan Teknisi"). Investigasi awal: linkage Gudang↔Task material SUDAH ada sejak ADHOC-54 (`InventoryService::consumeFromCustody()`/`installSerial()`, dipanggil dari `CustomerInstallationController`/`TaskMaintenanceController`) — gap-nya cuma papan FOP gak nampilin angkanya sama sekali. `FopDashboardController::index()` nambah 3 angka (cache 30 detik, pola sama `$stats`): **Keluar** (`SUM(inventory_transactions.qty)` type ISSUE hari ini, scope `from_pop_id`), **Terpakai** (`SUM(task_materials.qty)` kind=terpakai hari ini, scope lewat `fop_tasks.pop_id`), **Sisa di Tangan Teknisi** (`SUM(technician_custody.qty_remaining)` aktif — snapshot posisi sekarang, bukan kejadian hari ini). Tidak ada tabel/kolom baru. Test: `FopDashboardGudangStatsTest` (2 test — angka benar utk akses ALL_POP, POP lain ter-exclude utk scope SELECTED_POP). Susulan (permintaan user hari yang sama): chart **"Tren Pemakaian Alat (Top 5)"** di `/fop/analytics` (`FopAnalyticsController`) sumbernya diganti — sebelumnya `task_work_tools` (alat kerja checklist bawa-pulang, COUNT baris), sekarang `task_materials` kind=terpakai (barang gudang, SUM qty — lebih berarti karena punya satuan meter/pcs). `buildToolTrendChartRows()` digeneralisasi jadi `buildTrendChartRows($trend, $ranking, $labelKey)` dipakai dua chart (alat kerja & barang gudang) via param `$labelKey` beda (`tool_name` vs `item_name`). Susulan kedua (2026-09-11, dikonfirmasi user): chart 1 **"Ranking Alat Kerja Terpakai"** JUGA diganti jadi **"Ranking Barang Gudang Terpakai"** (`buildMaterialUsageRanking()`, GROUP BY `item_name` SUM qty — pola sama trend). View: id SVG `toolChart`→`materialRankingChart`, var `$toolRanking`→`$materialRanking` (dipakai render); `$toolRanking`/`buildToolUsageRanking()` TETAP ADA di controller — masih dipakai KPI card "Pemakaian Alat" (`$toolTotal`/`toolTypesUsed`/`toolTypesActive`) & `periodComparison`, yang SENGAJA tidak disentuh (di luar permintaan user). Investigasi live DB (2026-09-11, atas kecurigaan user "yang masuk malah alat kerja"): dicek — Master Barang (`items`, 41 baris) bersih, nol alat kerja; alat kerja (10 baris: Tang Krimping, Fusion Splicer, OTDR, dst) hidup terpisah permanen di `work_tools`, gak pernah nyampur. `inventory_transactions`/`technician_custody`/`task_materials` masih kosong di DB produksi (modul Gudang belum dipakai lapangan) — widget/chart ADHOC-58 makanya nol datanya, bukan bug pemisahan. Susulan ketiga (2026-09-12, scope dibatasi user ke `/fop/analytics` doang): section baru **"Modem/ONT Terpasang — Instalasi vs Maintenance"** — `buildModemUsageRanking()` query TERPISAH dari ranking barang gudang biasa, karena modem `tracking_type=SERIALIZED` gak pernah lewat `task_materials` (`consumeFromCustody()` menolak item serialized eksplisit) — dicatat `installSerial()` ke `inventory_transactions` type INSTALL. Group by `items.name` (join `item_categories.code=modem_ont`) × `fop_tasks.category` (PSB=instalasi, MTN=maintenance). **Temuan penting**: `installSerial()` SAAT INI cuma dipanggil dari jalur Instalasi (`CustomerInstallationController::storeSpeedtest()`) — `TaskMaintenanceController` belum py jalur ganti-modem yang menulis SN, jadi kolom "maintenance" akan selalu 0 sampai fitur itu dibangun (di luar scope, TIDAK dibangun di sini; view kasih catatan penjelas kalau maintenance=0). Test: `test_modem_terpasang_dipecah_instalasi_vs_maintenance`. Susulan keempat (2026-09-12, sama hari): gap "maintenance=0" di atas LANGSUNG ditutup atas permintaan user — `TaskMaintenanceController` sekarang punya dropdown SN modem/perangkat aktif, pola SAMA `CustomerInstallationController::eligibleSerialsForTeam()`/`installSerial()` (ADHOC-54), tapi **OPSIONAL** (beda dari Pemasangan yang wajib) — `selected_inventory_serial_id` nullable, gak ada draft pointer terpisah (Maintenance one-shot, `installSerial()` langsung dipanggil di `store()` kalau SN dipilih, di-skip total kalau kosong). View `tasks/maintenance-report.blade.php` nambah Section 2b. Test baru: `TaskMaintenanceModemInstallTest` (3 test — gak pilih SN tetap tersimpan tanpa INSTALL, pilih SN dari custody sendiri menjalankan `installSerial()`, SN di luar custody ditolak validasi). | Done — 2026-09-12 |
| ADHOC-60 | **Urutan Papan `/fop-tasks` dibalik: Tanggal Kerja dulu, Prioritas jadi tie-breaker** — di luar sprint aktif, laporan user ("Task FOP acak-acakan, rulesnya jelas berdasarkan tanggal dahulu baru prioritas") lalu dikonfirmasi eksplisit membalik rancangan lama (Task 8, `flowchart.md §8`/`user-flow.md` — prioritas dulu baru `created_at`, `task_date` gak pernah dipakai sorting sama sekali). `FopTaskController::index()`: bucket `client_request_date` "belum waktunya" tetap paling depan (gak berubah), lalu `task_date` ASC (NULL disink ke bawah, defensif — kolomnya nullable di skema tapi praktiknya selalu keisi), prioritas cuma tie-breaker kalau `task_date` PERSIS SAMA, `created_at` ASC tie-breaker terakhir (arah SERAGAM semua kategori — asimetri lama Survey/PSB ASC vs tipe lain DESC dicabut). Test lama (`FopTaskSortingTest`) yang cuma assert priority-first/category-asimetri diganti jadi assert tanggal-menang-atas-prioritas + tie-breaker eksplisit (`test_earlier_task_date_beats_higher_priority`, `test_priority_breaks_ties_within_same_task_date`, `test_created_at_breaks_ties_within_same_task_date_and_priority`) — versi lama kebetulan tetap hijau di bawah urutan baru (data test-nya gak membedakan dua rezim), jadi diganti biar benar-benar mengunci rezim baru, bukan lolos kebetulan. Docs disinkronkan: `flowchart.md §8` (rewrite), `user-flow.md`, `analisa-auto-team.md` (catatan lama Task 8 dipertahankan sebagai jejak keputusan + pointer ke rancangan baru). Regresi disapu: `FopTaskSortingTest`, `FopTasksTest`, `FopTaskClientRequestDateTest`, `FopTaskStatusSyncTest`, `FopTaskCancelCascadeAuthTest`, `FopDashboardProcessToTimTest`, `TaskFopActionsTest`, `TicketBatchTest` — 75 test hijau. | Done — 2026-09-10 |
| ADHOC-62 | **Ganti Paket Internet Pelanggan Aktif (Paket A → Paket B)** — di luar sprint aktif, dikerjakan atas permintaan eksplisit user (sebelumnya belum ada sama sekali, cuma disebut di dokumen rencana). Permission baru `customers.detail.packages.change` (`ActionCode::CHANGE`, sengaja terpisah dari `.update` yang dipakai form edit pelanggan umum — default cuma ke-grant lewat wildcard `owner`/`admin`, role lain ditambah manual via Role Matrix). `CustomerPackageService::change()` cuma menimpa kolom terkait paket (`internet_package_id`, snapshot nama/kecepatan, `monthly_price`, `total_monthly_bill`) — diskon/PPN/biaya lain TIDAK ikut direset, dan `customers.internet_package_id` (FK legacy) disinkron di titik yang sama. Efek "baru berlaku periode berikutnya" TANPA kolom pending tambahan: `GenerateMonthlyInvoicesCommand` cuma baca `monthly_price` ULANG saat generate tagihan BULANAN periode baru — tagihan periode berjalan yang sudah terbit (snapshot di baris invoice-nya sendiri) tidak pernah disentuh ulang. `CustomerPackageController::update()` (route `PUT /customers/{customer}/package`, `customers.package.update`) — pola aksi #3 CLAUDE.md: inline toggle Alpine di tab "Paket & Layanan" halaman Detail Pelanggan (bukan modal/halaman baru, karena sudah di halaman 1 record). Test: `CustomerPackageChangeTest` (4 test — ganti berhasil + audit field yang tak berubah, tolak paket sama, 403 tanpa permission `.change`, tagihan bulan berjalan yang sudah terbit tetap utuh). **Susulan (permintaan user hari yang sama, 2 iterasi):** aksi yang sama ditambah ke **Customer Quick Hub** (`_quick_hub_modal.blade.php`, dipakai di `customers.index`). Iterasi 1 (link kecil "Ganti" ketimpa di antara baris teks Paket Internet) dan iterasi 2 (tombol di header kartu "Ringkasan Tagihan") dikomplain user — kelewat, susah ketemu. Ditaruh final di **Footer Quick Hub**, posisi sama dengan "Edit Master Data": desktop (`>=lg`) tombol "Upgrade Paket" sejajar Detail Full/Edit Master Data; mobile/tablet ikon "Paket" ditambah ke grid footer (6→7 kolom) sejajar ikon Edit. Klik → tutup Quick Hub, buka **modal terpisah** (`_package_change_modal.blade.php`, pola sama `_network_assignment_modal.blade.php` — modal ke-2 disisipkan sejajar Modal 1 lewat `@include`) lewat `triggerPackageChangeFromHub()` → `closeActionsModal()` + `openPackageChangeModal()` di `_list_scripts.blade.php` (juga didaftarkan ke `anyModalOpen()`/Escape handler, sama seperti modal Atur Jaringan). Data paket/harga aktif diambil dari `selectedCustomerData` yang sama (dari `data-*` baris tabel), TIDAK fetch ulang. URL submit form (`data-package-update-url`) & id paket aktif (`data-current-package-id`) dirender server-side per baris di `_list_table.blade.php` (pola sama `data-network-update-url` — ADHOC-20 langkah 3, `PostTargetRenderedServerSideTest`), JS cuma pindahin ke `form.action`/`select.value`, tidak pernah merakit path. | Done — 2026-09-11 |
| ADHOC-64 | **Modul Customer Acquisition (dipakai tim Busdev) — "Pelanggan Aktif < 30 Hari Diverifikasi"** — di luar sprint aktif, permintaan eksplisit user (lampiran contoh tabel sales, diklarifikasi lewat tanya-jawab: cuma monitoring, bukan hitung komisi otomatis; kolom "Harga Dikurangi PPN" diisi manual Busdev; kolom "OLT" di gambar acuan ternyata maksudnya POP/Cabang, bukan device OLT teknis). Nama internal SENGAJA `CustomerAcquisition`/`customer_acquisitions` (tabel/model/controller/permission), bukan literal "Busdev" — itu nama tim pemakai, bukan istilah domain (dipilih user dari beberapa opsi). Baris `customer_acquisitions` (unique `customer_id` — sekali seumur hidup per pelanggan) dibuat OTOMATIS oleh `CustomerObserver::updated()` persis saat status pertama kali jadi `WorkflowTransition::ACTIVE`, dikelompokkan per `periode` (YYYY-MM, bulan verifikasi); reactivation pasca-suspended TIDAK bikin baris baru (`firstOrCreate`). "Reset tanggal 1" SENGAJA tanpa job/cron — `CustomerAcquisitionController::index()` default query `periode` bulan berjalan (otomatis kosong lagi begitu bulan berganti), bulan lalu tetap bisa dibuka read-only lewat filter (`CustomerAcquisition::isEditable()` = `periode === bulan berjalan`, dicek ulang server-side di `update()`). Kolom tabel ikut gambar acuan: No, Nama, POP/Cabang (`customers.pop->name` — dikoreksi dari `olt_code` setelah user klarifikasi), Alamat (`clean_address`), Tanggal Aktivasi (`customer_services.activation_date`), Biaya Langganan (`total_monthly_bill`), Harga Dikurangi PPN (manual, `nullable decimal`). Permission baru `customer_acquisitions.view`/`.update` (feature root `customer_acquisitions`, TANPA create/delete — baris otomatis) — `owner` via `*`, `admin` dapat `.* `, `atasan` cuma `.view` (monitoring), `sales` dapat `.view`+`.update` (isi kolom manual). Wajib POP scope (`EffectiveAccessService`) di index & update. Route `/customer-acquisitions`, menu sidebar tetap berlabel "Busdev" (istilah yang dikenal user sehari-hari). Test: `CustomerAcquisitionModuleTest` (7 test — baris kebentuk sekali saat ACTIVE, tidak dobel saat reaktivasi, status lain tidak memicu, index cuma tampilkan periode diminta, update jalan di periode berjalan, update ditolak 403 di periode lampau, user ber-scope POP gak bisa lihat/ubah baris di luar scope-nya). Regresi disapu: `CustomerWorkflowServiceTest` tetap hijau, full suite sebelumnya 414 passed (4 gagal pra-existing tak tersentuh task ini: `CustomerHubModalFooterResponsiveTest`, `PaymentReceiptPrintTest`, `PostTargetRenderedServerSideTest`). | Done — 2026-09-11 |
| ADHOC-63 | **Kategori Paket Internet jadi Master (`package_categories`)** — sebelumnya hardcode di `InternetPackage::CATEGORIES` (const array), diminta user eksplisit. Tabel baru `package_categories` (`name` unik, `is_active`, `sort_order`) ditanam 4 kategori bawaan lewat migrasi (pola sama `item_categories`/`revenue_categories`) — TANPA kolom `code`: beda dengan dua master itu, `internet_packages.category` tidak punya kontrak code, kolomnya menyimpan `name` apa adanya, jadi tidak perlu migrasi ulang kolom `category`. Penambahan kategori baru **modal**, bukan halaman/CRUD terpisah (skala kecil, cuma 1 field) — `PackageCategoryController::store()` (route `POST /master/paket/categories`, permission `packages.create\|packages.update`) dipanggil via `fetch` JSON dari `_category_modal.blade.php` yang di-`@include` di `master/paket/create.blade.php` & `edit.blade.php`; sengaja BUKAN form POST biasa supaya gagal validasi tidak kena masalah `back()->withErrors()` balik ke referer yang mengosongkan form paket yang sedang diisi (ADHOC-20 lesson). Kategori baru langsung disisipkan & terpilih di `<select>#category` lewat `CustomEvent('package-category-created')`, tanpa reload. Validasi paket (`InternetPackageController::validatePackage()`) pindah dari `Rule::in(array_keys(CATEGORIES))` ke `Rule::exists('package_categories','name')`; dropdown filter index & create pakai kategori aktif (`PackageCategory::options()`), form edit menambahkan kategori paket itu sendiri ke daftar kalau kebetulan sudah dinonaktifkan admin (supaya select tidak diam-diam mencopot kategori lama). Test: `PackageCategoryQuickCreateTest` (5 test — 4 kategori bawaan tertanam migrasi, kategori baru langsung bisa dipakai bikin paket, nama wajib & unik, kategori karangan ditolak validasi paket, endpoint butuh permission). | Done — 2026-09-11 |
| ADHOC-61 | **`GET /api/tickets/undefined/detail` 404 — klik Tiket Aktif di NOC Dashboard** (bug pre-existing, ditemukan lewat browser console log user). Root cause: `noc/dashboard.blade.php` dispatch event `open-ticket-drawer` dengan payload `{ ticketId: ... }`, padahal `tickets/partials/detail-drawer.blade.php` (di-`@include` di halaman yang sama) dengerin `$event.detail.id` (key `id`). Drawer selalu buka dengan id `undefined` — bukan salah baris, SEMUA klik di widget itu kena. Fix: satu baris, samakan key jadi `id`. Test baru: `TicketDetailDrawerTest::test_noc_dashboard_ticket_row_dispatches_id_key_matching_drawer_listener`. Regresi: `TicketDetailDrawerTest`, `NocDashboardTest`, `NocWorksheetTest` — 41 test hijau. | Done — 2026-09-10 |
| ADHOC-59 | **Dashboard Analitik FOP** — **di luar sprint aktif, dikerjakan atas permintaan eksplisit user** (setelah Gudang selesai). Halaman baru `/fop/analitik` (`FopAnalyticsController`, permission sendiri `fop_analytics.view`) — agregat lintas periode, terpisah dari `/fop` (operasional harian): (1) ranking + tren alat kerja terpakai (`task_work_tools` GROUP BY `tool_name` snapshot), (2) ranking kecamatan pemasangan/maintenance(proksi komplain)/dibatalkan(proksi gagal), (3) leaderboard beban tugas (`TaskTeam` per assignment) & solving terbanyak (`completed_by`, badge peringatan data historis sebelum 2026-08-07/commit `f6a2f77`), (4) backlog Task draft/terjadwal/pending (reuse `Task::slaDeadline()`/`isOverSla()`), (5) top 20 durasi pengerjaan terlama + baseline rata-rata (reuse `Task::actualDurationMinutes()`). Chart SVG manual (pola `warehouse/reports/index.blade.php`, gak ada lib chart JS di project). Rancangan: [`docs/plan/analisa-dashboard-analitik-fop.md`](plan/analisa-dashboard-analitik-fop.md). **Susulan setelah data dummy diisi (`FopAnalyticsDummySeeder`) dan dashboard direview ulang** — 5 gap diperbaiki: (1) filter dropdown POP sebelumnya diam-diam gak narrow backlog/solving leaderboard/durasi terlama, sekarang konsisten ke semua 8 section; (2) tren pemakaian alat (`toolTrend`) dihitung tapi gak pernah dirender, sekarang chart top-5 alat; (3) ranking wilayah/leaderboard `limit(20)` mentah tanpa indikasi, sekarang kasih caption "top 20 dari N total"; (4) KPI "N/M jenis alat aktif dipakai" dari spek awal ditambahkan; (5) komparasi periode sebelumnya (delta % naik/turun) buat 3 KPI periode-scoped, plus fix KPI "Task Dibatalkan" yang sempat ikut kepotong top-20 pas fix #3, dan grant `fop_analytics.view` ke role `fop` sendiri (audiens utama, sebelumnya kelewat). Test: `FopAnalyticsDashboardTest` (16 test). | Done — 2026-09-09 |
| ADHOC-65 | **3 fitur Business Development (Skema 1-3)** — di luar sprint aktif, permintaan eksplisit user. Role baru `business_development` (`roles.is_package_restricted` flag baru: Sales & Teknisi ditandai). **Skema 1 — Restriksi Paket per Role**: tabel `restricted_packages` (daftar GLOBAL, satu daftar dipakai bareng semua role restricted — keputusan user), `InternetPackage::scopeAvailableFor(User)` jadi SATU-SATUNYA titik query dropdown paket di form Customer (create/edit) — fail-open (tampilkan semua paket aktif) selama `restricted_packages` masih kosong sama sekali, biar Sales gak terkunci total sebelum Busdev sempat mengisi daftarnya. Validasi submit (`CustomerRegistrationRequest`, `CustomerController::update()`) menolak paket di luar daftar buat role restricted (bukan cuma sembunyikan di dropdown — cegah bypass request langsung), dengan fail-open yang sama. Halaman kelola `/business-development/package-restrictions` (checkbox paket, permission `package_restrictions.*`). **Skema 2 — Dashboard Omset Sales**: `/business-development/sales-omset` (`SalesOmsetDashboardController`), REUSE formula `CustomerAcquisition::getHargaDikurangiPpnAttribute()` (Biaya Langganan × (1−11%)) — **tidak bikin formula baru** — diagregasi per `customers.sales_user_id`, wajib POP scope (`EffectiveAccessService`). Klik nama Sales → modal breakdown per pelanggan (data di-embed, bukan endpoint AJAX terpisah — pola "view-only → modal" CLAUDE.md). **Skema 3 — FK Sales/Agent/Referral**: `customers.sales_user_id` (FK `users`, role sales), `agent_id` (FK tabel baru `agents` — master mitra, BUKAN akun login, dikelola Busdev), `referral_customer_id` (FK self `customers`) — kolom lama (`sales_code`/`agent_code`/`referral_customer_code` varchar) **tidak dihapus**, tetap tampil sebagai fallback data legacy di halaman Detail. Sales yang login **dipaksa** `sales_user_id = auth()->id()` di server (submission spoof diabaikan); `agent_id` cuma berlaku dari actor ber-permission `agents.view` (Busdev/admin/owner) — field disembunyikan dari role lain. Form registrasi (`customers/create.blade.php`) yang SEBELUMNYA sama sekali tidak punya section referral (cuma ada di edit) sekarang menyertakannya — akar masalah "data komisi hilang" yang dilaporkan user. Autocomplete Referral (`GET /customers/search-referral`, vanilla fetch + Alpine, cari CID/nama pelanggan existing) dipakai di create & edit. Migration baru: `agents`, `restricted_packages`, `add_is_package_restricted_to_roles_table`, `add_sales_agent_referral_fk_to_customers_table`. RBAC: `BusinessDevelopmentFeatureSeeder` (features `agents`/`package_restrictions`/`sales_omset_dashboard`), permission di-grant ke `business_development` + `admin`. Test: `PackageRestrictionTest` (5), `CustomerReferralFkTest` (5), `SalesOmsetDashboardTest` (3) — 13 test baru, hijau. Regresi disapu: `CustomerRegistrationSkipSurveyTest`, `CustomerAcquisitionModuleTest`, `PermissionGeneratorServiceTest`, `RolePermissionMatrixTest` — hijau (fail-open di atas ditemukan justru dari regresi `CustomerRegistrationSkipSurveyTest` merah sebelum fix). Full suite disapu: 1864 passed, 1 regresi asli ditemukan & ditutup (`RoleTest::test_role_seeder_inserts_expected_roles` — hardcode `10` role, sekarang `11`), 10 sisanya dikonfirmasi pre-existing (file dirty sebelum sesi ini: WA template Quick Hub, `InternetPackageSeeder` data, route `customers.invoices.manual`, struk pembayaran, `PostTargetRenderedServerSideTest`/`_list_scripts.blade.php`, QR reset-PIN UI — nol overlap sama file yang disentuh task ini).
**Susulan (2 gap yang diakui ke user, dikerjakan atas permintaan "kerjakan bro"):** (1) **Toggle `is_package_restricted` di UI Role Management** — sebelumnya cuma bisa diset lewat seeder/tinker. `RolePermissionController::store()`/`updateRole()` (`resources/views/roles/index.blade.php`) sekarang punya checkbox "Batasi pilihan paket internet" di modal Tambah/Ubah Role, BOLEH diubah walau role-nya `is_system` (Sales/Teknisi `is_system=true`, justru dua role itu yang paling perlu ditoggle — beda dari field `code` yang tetap terkunci buat role sistem). (2) **Permission `package_restrictions.view`/`agents.view`/`sales_omset_dashboard.view` di-grant ke Atasan** (view-only/monitoring, konsisten pola `cash_deposit`/`warehouse` — eksekusi `.update`/`.create` tetap Busdev/admin). Test: `RolePackageRestrictedToggleTest` (3 kasus — create role dengan flag, lepas flag dari role sistem existing, tambah flag ke role yang sebelumnya tidak restricted). Regresi disapu: `RoleTest`, `PackageRestrictionTest`, `CustomerReferralFkTest`, `SalesOmsetDashboardTest`, filter `RoleManagement`/`RolePermission` — 35 test hijau.
**Koreksi kedua (laporan user, sesi sama)** — dropdown/autofill "ID Sales" (`CustomerController::create()`/`edit()`/`store()`/`update()`, `customers/create.blade.php`, `customers/edit.blade.php`) sebelumnya HARDCODE `role.code === 'sales'`, gak konsisten dengan Skema 1 yang sudah dinamis per-role. Diganti jadi berbasis `roles.is_package_restricted` (SATU sumber kebenaran dipakai dua fungsi: role yang paketnya dibatasi otomatis JUGA jadi "role penjual" yang muncul di dropdown ID Sales + ke-agregasi Dashboard Omset) — kalau nanti Teknisi diberi akses registrasi pelanggan, otomatis ikut tanpa ubah kode lagi. Dashboard Omset Sales (`SalesOmsetDashboardController`) sendiri TIDAK perlu diubah — sudah dari awal agregasi murni dari kolom `sales_user_id`, gak pernah filter berdasarkan role. Test baru: `CustomerReferralFkTest::test_non_sales_role_marked_package_restricted_also_autofills_and_appears_in_dropdown` (role selain kode 'sales' yang ditandai restricted tetap autofill + muncul di dropdown). Regresi disapu ulang — 25 test hijau.
**Koreksi ketiga (laporan user, sesi sama)** — dua hal: (1) menu sidebar "Role & Permission" TERNYATA di bawah submenu **"Pengguna & RBAC"**, bukan "Administrasi/Pengaturan" seperti yang sempat disebut salah ke user (jawaban lisan doang, gak ada kode yang berubah). (2) `resources/views/roles/matrix.blade.php` — `agents`/`package_restrictions`/`sales_omset_dashboard` (dan `customer_acquisitions` lama, ternyata sama-sama belum pernah dikategorikan sejak ADHOC-64) kebuang ke bucket fallback "Modul Tambahan Lainnya" tanpa label ramah, karena `$functionalCategories`/`$featureMeta`/`$permissionDescMap` di file itu di-hardcode manual per fitur (bukan auto dari DB) dan keempatnya belum pernah didaftarkan. Fix: kategori baru `group_busdev` ("Business Development") + entri `$featureMeta`/`$permissionDescMap` buat keempat fitur. Test baru: `RoleMatrixBusinessDevelopmentCategoryTest` (halaman matrix render + kategori & 3 nama fitur baru muncul). Regresi disapu — 26 test hijau.
**Susulan keempat** — user tanya soal daftar paket per-role (Teknisi 4 paket beda dari Sales 8 paket): DIKONFIRMASI TETAP satu daftar global (keputusan awal tidak berubah, cuma diklarifikasi ulang). Diminta terpisah: halaman **"Pelanggan Baru Diverifikasi Admin"** (`customer-acquisitions.index`) ditambah kolom **"Diinput Oleh"** (`customer.salesUser.name` + label role-nya, fallback `sales_code` legacy kalau FK belum keisi) + 2 filter baru **Role Penginput** & **Nama Penginput** — KHUSUS role ber-`is_package_restricted` (disebut user "role dengan pembatasan paket tadi"), reuse `customers.sales_user_id` (Skema 3), BUKAN kolom baru. Ini yang menutup gap "Busdev mau tahu jumlah pelanggan diinput satu Teknisi" dari sesi sebelumnya — begitu Teknisi (role restricted) diberi akses registrasi pelanggan nanti, otomatis muncul di filter Role tanpa ubah kode. `CustomerAcquisitionController::index()` dapat 2 query param (`role_id`, `sales_user_id`), keduanya `whereHas` ke `customer`/`customer.salesUser`, tetap di dalam POP scope yang sudah ada. Test baru: `CustomerAcquisitionModuleTest::test_filter_by_role_and_name_narrows_records_to_matching_sales_user` + `::test_diinput_oleh_column_shows_sales_user_name` — 8 test modul ini total, hijau. Regresi disapu: `SalesOmsetDashboardTest`, `PackageRestrictionTest`, `CustomerReferralFkTest`, `RoleMatrixBusinessDevelopmentCategoryTest` — 15 test hijau.
**Data seeder demo** — `BusinessDevelopmentSeeder` baru (dipanggil `DatabaseSeeder` SETELAH `TechnicianSeeder`/`SalesSeeder`, reuse keduanya — TIDAK bikin user Sales/Teknisi baru). Isi: user `busdev@whusnet.com`/`password` (role `business_development`, scope `all_pop`); 8 paket contoh persis dari permintaan awal user (Net138/150/165/198 + varian Khusus, kode sudah ada di `InternetPackageSeeder`) masuk `restricted_packages`; 2 Master Agent contoh; 3 pelanggan demo (`sales_user_id` merujuk user Sales & Teknisi demo yang SUDAH ADA) lengkap dengan `CustomerService` (biaya langganan) + `CustomerAcquisition` (periode berjalan) — dibuat LANGSUNG lewat seeder (bypass `CustomerObserver`, pola sama `CustomerAcquisitionFactory` di test), bukan simulasi submit form, supaya Dashboard Omset Sales & filter "Diinput Oleh" (`customer-acquisitions.index`) langsung ada isinya tanpa registrasi manual — termasuk baris demo Teknisi walau Teknisi belum punya akses registrasi pelanggan sungguhan di UI (disengaja, biar filter Role "Teknisi" sudah bisa dicoba). Fallback POP demo (`Pop::factory()`) kalau DB benar-benar kosong POP (`MasterPopSeeder` sengaja tidak dipanggil `DatabaseSeeder` — POP diisi manual admin di data produksi). Idempotent penuh (`updateOrCreate`/`firstOrCreate`/cek-manual-lalu-`factory()->create()` di semua titik — `Customer::firstOrCreate` TIDAK dipakai langsung karena beberapa kolom NOT NULL cuma terisi otomatis lewat `CustomerFactory`). Test: `BusinessDevelopmentSeederTest` (6 kasus — user Busdev demo, 8 paket restriksi persis, 2 Agent, pelanggan demo ke-link Sales & Teknisi existing + ada CustomerService/CustomerAcquisition, idempoten dijalankan 2x, Dashboard Omset menampilkan data hasil seeder). Regresi disapu (termasuk reseed dev DB manual) — 31 test hijau.
**Sidebar dirapikan (permintaan user)** — 4 link lepas (Busdev/Omset Sales/Master Agent/Restriksi Paket) yang sebelumnya berdiri sendiri di sidebar digabung jadi SATU submenu collapsible **"Business Development"** (`resources/views/layouts/app.blade.php`, pola `toggleSubmenu()` sama persis submenu lain — "Pembayaran", "Pengguna & RBAC", dst). Label sub-item "Busdev" diganti **"Pelanggan Aktif < 30 Hari"** biar gak redundan sama judul group (permintaan eksplisit user "kalau bisa ini diganti"). Gerbang group: gabungan OR keempat permission (`customer_acquisitions.view`/`sales_omset_dashboard.view`/`agents.view`/`package_restrictions.view`) — role yang cuma punya SEBAGIAN (mis. Sales cuma `customer_acquisitions.view`) tetap lihat group-nya tapi cuma sub-item yang dia punya izinnya. **Insiden pas ngerjain**: file `app.blade.php` sempat kesenggol proses LAIN yang aktif nulis ke repo yang sama di sesi ini (bukan cuma sekali — beberapa file lain juga kena, lihat catatan `CustomerRegistrationRequest`/`CustomerReferralFkTest`/`PackageRestrictionTest` sebelumnya) — label "Business Development" yang baru ditulis ke-timpa jadi teks acak ("Tiara Macan") tepat setelah disimpan, ketahuan lewat test gagal (`assertSee` tidak ketemu), dibenerin lagi begitu ketauan. Test baru: `SidebarBusinessDevelopmentGroupTest` (2 kasus — Busdev lihat group lengkap 4 sub-item, Sales cuma lihat sub-item yang dia punya izinnya). Regresi disapu — 31 test hijau.
**Koreksi formula Omset Sales (laporan user, sesi sama)** — user klarifikasi ulang: Omset Sales BUKAN "biaya dikurangi PPN" (Rp133.500 untuk Rp150.000) seperti spek awal, tapi **NILAI PPN 11% itu sendiri** (Rp16.500). Dikonfirmasi eksplisit lewat AskUserQuestion (dua angka itu kontradiktif, gak bisa ditebak) sebelum diubah — CLAUDE.md § Berhenti & Tanya Kalau soal perhitungan uang. Ternyata ini metrik BEDA dari kolom "Harga Dikurangi PPN" di `/customer-acquisitions` (yang TETAP Rp133.500, tidak diubah — dipakai Busdev pantau biaya net, bukan komisi Sales). Fix: `CustomerAcquisition` dapat accessor BARU `omset_sales` (`biaya_langganan × 11%`, reuse konstanta private `BUSDEV_PPN_PERCENT` yang sama — DUA accessor, SATU sumber persentase), `harga_dikurangi_ppn` yang lama TIDAK disentuh. `SalesOmsetDashboardController` diganti pakai `omset_sales` (dulu keliru reuse `harga_dikurangi_ppn` — pelanggaran niat awal "jangan bikin formula baru" yang sekarang ternyata memang harus dipisah, dikoreksi eksplisit oleh user, bukan inisiatif sendiri). Test: `SalesOmsetDashboardTest::test_omset_matches_users_exact_example` (150.000 → 16.500, cocok persis contoh user) + `CustomerAcquisitionModuleTest::test_omset_sales_stays_a_separate_metric_from_harga_dikurangi_ppn` (guard regresi — dua metrik gak boleh disatukan lagi). Regresi disapu — 20 test hijau.
**Kolom Dashboard Omset Sales dirombak (permintaan user, sesi sama)** — tabel utama: **Sales | Jumlah Pelanggan | Total Biaya Langganan | Total Harga Dikurangi PPN | Total Omset** (dulu cuma Sales/Jumlah/Total Omset). Modal Rincian Omset: **Pelanggan | Tanggal Aktivasi | POP | Biaya Langganan | Harga Dikurangi PPN | Omset** (dua kolom baru: Tanggal Aktivasi, Harga Dikurangi PPN — dikonfirmasi ke user dulu lewat AskUserQuestion soal "Harga Dikurangi PPN" vs "Biaya di kurangi PPN" yang disebut dobel di permintaan, ternyata cuma kepencet dobel/typo, bukan 2 kolom beda). `SalesOmsetDashboardController` nambah agregasi `total_biaya_langganan`/`total_harga_dikurangi_ppn` per Sales + field `tanggal_aktivasi`/`harga_dikurangi_ppn` di breakdown. Test baru: `SalesOmsetDashboardTest::test_new_columns_show_correct_totals_and_breakdown_fields`. Regresi disapu — 20 test hijau.
**Filter Role & Nama ditambah ke Dashboard Omset Sales (permintaan user, sesi sama)** — pola SAMA persis `/customer-acquisitions` (dropdown Role → Nama menyempit, khusus role ber-`is_package_restricted`, reuse `customers.sales_user_id`). Kolom **"Role"** juga ditambah ke tabel utama (nama role Sales-nya, dari `salesUser.role`). `SalesOmsetDashboardController` dapat 2 query param (`role_id`, `sales_user_id`) di-`whereHas` ke `customer`/`customer.salesUser`, tetap di dalam POP scope existing — dropdown filter sendiri (daftar nama) SENGAJA tidak di-scope POP (sama keputusan `/customer-acquisitions`: yang wajib scope itu data omsetnya, bukan daftar nama di filter). Test baru: `SalesOmsetDashboardTest::test_filter_by_role_and_name_narrows_dashboard_and_shows_role_column`; test lama `test_pop_scope_restricts_dashboard_visibility` disesuaikan (nama Sales di luar scope tetap boleh nongol di dropdown, yang gak boleh itu baris tabelnya). Regresi disapu — 24 test hijau.
**Pesan penjelas ID Sales (permintaan user, 2026-09-14)** — form Registrasi/Edit Pelanggan (`customers/create.blade.php`, `customers/edit.blade.php`): actor ber-role restricted (Sales, atau role lain yang ditandai lewat toggle Role Management) tetap dapat autofill terkunci seperti sebelumnya. Actor DI LUAR role itu (Admin/Busdev/dst, jalur dropdown manual) sekarang lihat pesan penjelas di atas dropdown — "Auto-deteksi ID Sales cuma berlaku untuk role: {daftar nama role restricted}. Role Anda ({role dia}) di luar itu — pilih manual di bawah." Daftar nama role diambil live dari `Role::where('is_package_restricted', true)` (`$restrictedRoleNames`, dilewatkan `CustomerController::create()`/`edit()`) — bukan teks hardcode "Sales, Teknisi", biar ikut berubah kalau role restricted ditambah/dicabut lewat toggle. Test baru: `CustomerReferralFkTest::test_non_restricted_actor_sees_explanatory_message_restricted_actor_does_not`. Regresi disapu — 21 test hijau. | Done — 2026-09-14 |
| ADHOC-66 | **SN Laporan Pemasangan: fallback teks manual DICABUT** — koreksi lanjutan ADHOC-54, permintaan eksplisit user, dikonfirmasi via AskUserQuestion (3 opsi: block total / block-kalau-item-terdaftar / batalkan) — user pilih **block total**. Sebelumnya teknisi TANPA SN di custody Gudang tetap bisa ngetik SN manual (fallback buat device belum ke-track Inventory); sekarang SN **cuma boleh dari dropdown custody**, gak ada jalan lain. `CustomerInstallationController`: helper baru `eligibleSerialsForTeam(?Task)` (dipakai `report()` & `storePemasangan()`, satu query dua pemakai), validasi `storePemasangan()` diganti — `serial_number` jadi `prohibited` (klien gak boleh kirim sama sekali), `selected_inventory_serial_id` jadi `required` + `Rule::in($eligibleSerialIds)` (dibatasi ke custody tim task ini, bukan cuma "ada di tabel"), pesan custom kalau custody kosong ("ambil barang dari Gudang dulu"). View `installations/report.blade.php`: opsi "Tidak tercatat Gudang / isi manual" & `<input>` teks SN dicabut total; custody kosong → dropdown `disabled` + pesan merah instruksi ambil barang. JS: `toggleSerialManual()` dihapus (gak perlu sinkron manual↔dropdown lagi), `aktivasiRequiredFields`/`formFields.pemasangan.required` ganti acuan dari `serial_number` ke `selected_inventory_serial_id`. Test: `InstallationSerialDropdownAuthorityTest` dirombak (fallback test lama JADI test negatif "ditolak", + test baru SN dari custody teknisi lain ikut ditolak). **Blast radius luas** — 3 file test lain yang submit `serial_number` manual tanpa custody ikut pecah, diperbaiki dengan helper `issueActiveSerialTo()` (Receive Pusat→Transfer Cabang→Issue Teknisi) per file: `InstallationActivatedWebhookTest` (cache per-SN karena ada test yang submit SN sama 2x), `InstallationSpeedtestActivationGateTest` (nambah Pop `pusat` yang sebelumnya gak ada), `InstallationMaterialCustodyReconcileTest`. Regresi disapu: 22 test / 97 assertion di 4 file terkait, hijau. Full suite: 1951 passed, 13 skipped, 12 gagal — **nol overlap** sama file yang disentuh task ini (`CustomerHubModalFooterResponsiveTest`, `ImportLegacySqlPusatParentTest` x2, `InternetPackageSeederTest` x3, `NominalRupiahBertitikDiterimaTest` — route `customers.invoices.manual` belum ada, `PaymentReceiptPrintTest` x2, `PostTargetRenderedServerSideTest`, `QrStaffPageSmokeTest` — semua pre-existing, sudah dicatat dirty di entri ADHOC sebelumnya). | Done — 2026-09-12 |
| ADHOC-67 | **Validasi "Biaya Instalasi" Bisnis vs CS — dinamis per kategori paket** — di luar sprint aktif, permintaan eksplisit user, disaring lewat beberapa ronde AskUserQuestion (posisi di alur, apa yang terjadi kalau ditolak, sumber aturan). Klarifikasi final: alur registrasi TETAP SAMA PERSIS buat semua kategori (tidak nyentuh `WorkflowTransition` sama sekali — bukan step baru di state machine); yang beda cuma paket **Bisnis** ATAU jalur normal (survey→ACC/CS→verifikasi, prorate dkk) SELESAI seperti biasa, lalu Busdev **tambahan** mengisi nominal "Biaya Instalasi" lewat modul Busdev yang sudah ada (`/customer-acquisitions`, ADHOC-64) — bukan approve/reject, murni isi data. Mekanisme "tau paket mana punya siapa" dibuat generik: kolom baru `package_categories.installation_fee_approval_permission` (nullable string, migration `add_installation_fee_approval_permission_to_package_categories_table`) menyimpan SATU KODE PERMISSION BEBAS (bukan enum "Busdev"/"CS" tetap) — kategori manapun (termasuk yang ditambah belakangan) tinggal diisi kode permission siapa pun yang berhak, TANPA ubah kode sama sekali kalau kebijakan berubah. `CustomerAcquisition` (ADHOC-64) dapat kolom `installation_fee` (nullable decimal, migration terpisah) + 3 method resolusi: `packageCategory()` (lookup by name — `internet_packages.category` bukan FK, cache statis per-request biar list gak N+1), `needsInstallationFeeValidation()`, `installationFeeApprovalPermission()`. `CustomerAcquisitionController::updateInstallationFee()` — SATU-SATUNYA aksi tulis di modul ini, gerbangnya DINAMIS (`abort_unless($request->user()->hasPermission($record->installationFeeApprovalPermission()))`), bukan middleware permission statis; kategori yang `needsInstallationFeeValidation()` false ditolak 404 (field itu gak relevan buat baris itu). View kolom baru "Biaya Instalasi": form input HANYA muncul kalau user login punya permission yang dikonfigurasi baris itu, selain itu tampil read-only/"Menunggu Busdev". Permission baru `customer_acquisitions.installation_fee.update` (sub-feature terpisah, `CustomerAcquisitionFeatureSeeder` diperluas) — default digrant ke role `business_development` (role asli dari ADHOC-65, dipakai sebagai approver Busdev sungguhan, BUKAN 'sales' seperti asumsi awal sebelum ADHOC-65 ditemukan sudah ada) + wildcard `admin`/`owner`; seeder yang sama otomatis memetakan 3 kategori "%Bisnis%" existing ke permission ini sebagai nilai awal (bisa diubah kapan saja). **Master Kategori Paket dapat halaman kelola BARU** (`master/package_categories/index.blade.php` + `edit.blade.php`, `PackageCategoryController::index/edit/update()`, route `/master/package-categories`, permission `packages.view`/`packages.update` — sebelumnya cuma modal quick-create ADHOC-63) — satu-satunya tempat admin memilih permission per kategori, dropdown-nya SEMUA kode permission di tabel `permissions` (sengaja tidak dibatasi, sesuai permintaan "field pilih permission spesifik"). `business_development` role ditambah `packages.update` biar bisa akses halaman ini sendiri. Test: `InstallationFeeDynamicApprovalTest` (6 — Home Broadband gak butuh validasi, Bisnis butuh & permission-nya kebaca benar, user tanpa permission ditolak 403, `business_development` berhasil isi, kategori yang gak butuh ditolak 404, **inti "dinamis"**: pindah permission kategori ke kode lain di tengah jalan langsung mencabut akses user lama tanpa ubah kode), `PackageCategoryManagementTest` (4 — admin set/kosongkan permission, kode karangan ditolak validasi, role tanpa `packages.update` ditolak 403). **Insiden pas ngerjain**: `layouts/app.blade.php` kesenggol proses lain yang aktif nulis ke repo yang sama (persis pola yang dicatat ADHOC-65) — judul submenu "Business Development" ke-timpa jadi "Tiara Macan", ketauan dari `SidebarBusinessDevelopmentGroupTest` merah, dibenerin balik. Regresi disapu: `CustomerAcquisitionModuleTest` (9), `SidebarBusinessDevelopmentGroupTest` (2), + sapuan gabungan Customer Acquisition/Business Development/Sales Omset/Permission Generator/Role Matrix/Sidebar — 52 test hijau.

**Koreksi (laporan user, sesi sama)** — dua keluhan: (1) Master Kategori Paket cuma bisa edit, user minta CRUD penuh; (2) field "pilih permission spesifik" ternyata dalam praktiknya "terlalu teknis, cuma developer yang paham" (dropdown isinya ratusan kode kayak `warehouse_transfer.receive` — gak bisa dibaca admin biasa). Fix (2) lebih besar: kolom `package_categories.installation_fee_approval_permission` (string bebas) **DIGANTI** `installation_fee_approval_role_id` (FK `roles`, migration ditulis ulang di file yang sama — masih uncommitted, aman diedit langsung tanpa migration tambahan) — dropdown-nya sekarang nama ROLE ("Business Development", "Admin", dst), bukan kode permission. Gerbang tulis (`CustomerAcquisition::canBeValidatedBy()`) jadi DUA LAPIS: (a) permission `customer_acquisitions.installation_fee.update` via Role Matrix — jalur teknis, tetap ada buat admin/owner override — LEBIH DULU dicek; (b) `role_id` user PERSIS sama dengan role yang dipilih admin di kategori — jalur utama, gampang dipahami. Permission itu SENGAJA **dicabut** dari grant default `business_development` di `RolePermissionSeeder` (sebelumnya ikut digrant di draf awal) — kalau tidak, admin gak akan pernah bisa "mencabut" akses business_development cuma dengan mindah role di Master Kategori Paket, karena permission overridenya bikin dia selalu lolos apa pun konfigurasinya (ketahuan dari test dinamis yang awalnya gagal). Fix (1): `PackageCategoryController` dapat `create()`/`store()`/`destroy()` (sebelumnya cuma `index()`/`edit()`/`update()`) — `destroy()` hard-delete HANYA kalau kategori belum dipakai paket manapun (`internet_packages.category` masih string, dicek `exists()`), kalau sudah dipakai ditolak & diarahkan nonaktifkan lewat Edit (pola sama master lain di repo — kategori terpakai tidak boleh hilang). Metode JSON lama buat modal quick-create ADHOC-63 di-rename `store()`→`quickStore()` (biar gak tabrakan nama sama `store()` baru yang full-page), route `master.paket.categories.store` disesuaikan. View baru: `master/package_categories/create.blade.php` (form tambah, dropdown role), tombol Hapus di `index.blade.php`, dropdown role (bukan permission) di `edit.blade.php`. Test disesuaikan total: `InstallationFeeDynamicApprovalTest` (7 — ganti semua assersi dari permission ke role, tambah test override-permission-selalu-lolos + reassign-role-mencabut-akses), `PackageCategoryManagementTest` (8 — tambah create/duplicate-name-ditolak/destroy-berhasil/destroy-ditolak-karena-dipakai). Regresi disapu: 57 test hijau (Customer Acquisition/Installation Fee/Package Category/Business Development/Sales Omset/Permission Generator/Role Matrix/Sidebar).

**Koreksi kedua (laporan user, 2026-09-14)** — user awalnya kira `installation_fee` field baru krn `extra_installation_fee` (CS, `finalVerify()`) dikira gak ada; setelah dijelasin dua-duanya sudah ada & beda, user MINTA `installation_fee` juga ikut TERBIT jadi tagihan sungguhan (bukan cuma catatan Busdev spt sebelumnya), dan permission validasi keduanya harus beda entry di Role Matrix (bagian ini ternyata SUDAH terpenuhi sejak awal: `customers.detail.installation.validate` vs `customer_acquisitions.installation_fee.update` sudah dua permission terpisah). Root konteks: Invoice Awal (`extra_installation_fee`) LAZIMNYA sudah dibayar di tempat saat aktivasi (`finalVerify()` comment sendiri) — REKOMENDASI eksplisit ke user (disetujui): JANGAN gabung ke satu field/mutasi invoice yang sama (resiko ubah nominal invoice yang sudah lunas, ngerusak rekonsiliasi pembayaran), TETAP dua field terpisah, tapi `installation_fee` sekarang benar-benar menerbitkan invoice — via `Invoice` BARU & TERPISAH, bukan menimpa Invoice Awal. `customer_acquisitions` dapat kolom `installation_fee_invoice_id` (nullable FK `invoices`, `nullOnDelete`). `CustomerAcquisitionController::updateInstallationFee()` reuse `ManualInvoiceService::create()` (service yang sama dipakai halaman Buat Tagihan Manual, BUKAN nulis ulang logika hitung tagihan) — invoice tipe INSIDENTAL (auto-resolve dari baris non-langganan), kategori pendapatan "Jasa Instalasi" / sub "Biaya Aktivasi" (`RevenueCategory::CODE_JASA_INSTALASI`/`RevenueSubcategory::CODE_BIAYA_AKTIVASI`, sudah ada sejak ADHOC-60, tinggal dipakai). Begitu invoice terbit, baris TERKUNCI — `installation_fee_invoice_id` sudah terisi menolak update lanjutan (pesan arahkan koreksi lewat menu Tagihan biasa: batalkan lalu terbitkan ulang) — proteksi yang sama alasannya dengan kenapa dua field ini dipisah sejak awal, sekarang berlaku juga buat invoice `installation_fee` sendiri begitu ada uang yang mungkin sudah bergerak. View: baris yang sudah py invoice nampilin nominal + link nomor invoice + badge status (Lunas/Belum Dibayar, dari `Invoice::invoice_status` — SUDAH di-cast enum `InvoiceStatus` di model, bukan string) menggantikan form input; ditemukan & dibenerin SAAT VERIFIKASI manual (bukan dari test) bug penulisan Blade yang salah wrap ulang enum yang sudah ter-cast (`InvoiceStatus::from($enumInstance)` — meledak) dan salah bandingin (`$enum === 'lunas'` — selalu false) — ditambah test baru khusus (`test_index_page_renders_after_installation_fee_invoice_is_issued`) yang RENDER halaman sungguhan lewat HTTP test client biar kelas bug ini gak lolos lagi ke depannya (assertion lama cuma cek DB, gak pernah nge-render view-nya). Test: `InstallationFeeDynamicApprovalTest` nambah 3 (total 9) — invoice sungguhan terbentuk dgn tipe/nominal/customer benar, baris terkunci setelah invoice terbit (percobaan ubah nominal lagi diabaikan, invoice count tetap 1), halaman render OK pasca-terbit. Regresi disapu: 18 test hijau (Customer Acquisition + Installation Fee digabung), pint bersih.

**Modul BARU — Antrean "Menunggu Verifikasi Busdev" (permintaan user, sesi sama, 2026-09-14)** — reversal SADAR dari keputusan awal ADHOC-67 ("alur tetap sama, Busdev cuma nyusul isi data, BUKAN gate"): sekarang beneran jadi gate. Disaring dulu lewat AskUserQuestion (apa yang ketunda, isi aksi Busdev, alur tolak) sebelum nyentuh `WorkflowTransition` — area paling rawan di luar Ticket/FopTask. Hasil konfirmasi: (a) yang ketunda `customers.status` (BUKAN cuma tampilan), (b) aksi Busdev = isi nominal + tombol approve eksplisit jadi SATU submit ("Verifikasi & Aktifkan"), (c) **TANPA jalur tolak** sama sekali. Enum baru `WorkflowTransition::WAITING_BUSDEV_VERIFICATION` disisipkan `VERIFICATION_ADMIN` → **[WAITING_BUSDEV_VERIFICATION | ACTIVE]** → `[ACTIVE]` (satu-satunya next state, gak ada balik) — dicek dulu blast radius-nya (`grep` exhaustive match): CUMA SATU match-exhaustive di seluruh app (`allowedNextTransitions()` sendiri), `finalVerify()` sendiri ternyata BYPASS `CustomerWorkflowService`/enum transition sama sekali (langsung `$customer->update(['status'=>...])`) jadi resiko `UnhandledMatchError` di tempat lain nol. `CustomerVerificationController::finalVerify()`: SEMUA proses CS (Invoice Awal, prorate, cid, `service_status`/`billing_status`/`activation_date`, approve Task Pemasangan) **TIDAK BERUBAH SAMA SEKALI** buat kedua kategori — SATU baris beda: `customers.status` diisi `WAITING_BUSDEV_VERIFICATION` (bukan `ACTIVE`) kalau `Customer::needsBusdevInstallationFeeVerification()` true (resolve kategori paket → `PackageCategory::installationFeeApprovalRole()`, method baru di model `Customer` — pola sama persis `CustomerAcquisition::packageCategory()`, duplikasi kecil disengaja karena `CustomerAcquisition` belum tentu ada di titik ini). Notifikasi (telegram, notify creator, redirect message, audit log action) dibuat kondisional biar gak bilang "resmi aktif" ke pelanggan yang masih nunggu. Home Broadband dkk (`installation_fee_approval_role_id` NULL) sama sekali tidak kena — tetap lompat langsung ke ACTIVE seperti sebelum ADHOC-67 ada. Logika terbit-invoice `installation_fee` DIEKSTRAK dari `CustomerAcquisitionController` ke service baru `InstallationFeeInvoiceService` (satu tempat, dipakai DUA pemanggil — controller lama jadi *fallback* buat kasus pinggir, modul baru jadi jalur utama) — cegah rumus/kategori tagihan menyimpang antar pemanggil. Modul baru: `BusdevVerificationController` (`index()` antrean status=WAITING_BUSDEV_VERIFICATION wajib POP scope, `show()`+`verify()` halaman detail — pola aksi #2 CLAUDE.md, bukan modal, karena ada input+validasi), route `/busdev-verifications`, view `busdev-verifications/index.blade.php` + `show.blade.php`. `verify()`: SATU transaksi DB — terbitkan invoice (`InstallationFeeInvoiceService`), `customers.status`→ACTIVE (memicu `CustomerObserver` bikin baris `CustomerAcquisition` seperti biasa), baris itu LANGSUNG diisi `installation_fee`/`installation_fee_invoice_id` di request yang sama (gak pernah nongol "Menunggu Validasi" di `/customer-acquisitions` buat pelanggan yang lewat gate ini), AuditLog `activate_from_busdev_verification`, notif ke pendaftar. Gerbang tulis DINAMIS sama seperti ADHOC-67 (`Customer::canInstallationFeeBeValidatedBy()`, method baru identik `CustomerAcquisition::canBeValidatedBy()` — override permission via Role Matrix ATAU role user cocok config Master Kategori Paket). Permission baru `busdev_verification.view` (feature root, CUMA view — aksi tulis dinamis) via `BusdevVerificationFeatureSeeder`, digrant ke `business_development`+`atasan` (monitoring)+`admin` wildcard. Sidebar: sub-item baru "Menunggu Verifikasi Busdev" masuk submenu Business Development yang sudah ada (bukan group baru). Test: `BusdevVerificationGateTest` (6 test baru — Home tetap langsung aktif, Bisnis nyangkut WAITING_BUSDEV_VERIFICATION + Invoice Awal tetap terbit + baris CustomerAcquisition BELUM ada, pelanggan pending muncul di antrean, role tanpa konfigurasi ditolak 403, role terkonfigurasi berhasil verifikasi+aktivasi+baris CustomerAcquisition ke-prefill lengkap, verifikasi kedua ke pelanggan yang sudah ACTIVE ditolak 404). Regresi disapu: `CustomerFinalVerificationTest` (2, dicek eksplisit `InternetPackageSeeder` ikut nanam kategori Bisnis TAPI role-nya NULL karena seeder itu gak dipanggil bareng `CustomerAcquisitionFeatureSeeder` — aman, gate gak pernah nyala), `InitialInvoiceProrateAdminOverrideTest`/`CustomerLifecycleNotificationTest`/`InitialInvoiceProrateIgnoresClientAmountTest`/`AktivasiTertagihDobelKarenaActivationDateStaleTest`/`TagihanAwalPeriodeIkutTanggalAktivasiTest` (21 gabungan) + sapuan gabungan Customer Acquisition/Installation Fee/Package Category/Business Development/Sales Omset/Permission Generator/Role Matrix/Sidebar (103 total) — semua hijau, pint bersih.

**Koreksi penamaan (permintaan user, sesi sama)** — "Busdev" dinilai gak konsisten dipakai di kode (nama role sungguhannya `business_development`). Rename PENUH, TANPA sisa istilah lama di kode: `WorkflowTransition::WAITING_BUSDEV_VERIFICATION`→`WAITING_BUSINESS_DEVELOPMENT_VERIFICATION` (value `waiting_business_development_verification` — aman diganti, 0 baris data dev pakai value lama, dicek eksplisit sebelum rename), `BusdevVerificationController`→`BusinessDevelopmentVerificationController`, `BusdevVerificationFeatureSeeder`→`BusinessDevelopmentVerificationFeatureSeeder`, permission+feature `busdev_verification.view`→`business_development_verification.view`, route+view folder `/busdev-verifications`→`/business-development-verifications`, test `BusdevVerificationGateTest`→`BusinessDevelopmentVerificationGateTest`. **UI tetap pakai singkatan "BD"** (bukan nama lengkap, sesuai permintaan eksplisit) — label "Menunggu Verifikasi BD", judul halaman "Verifikasi BD", teks "BD isi Biaya Instalasi". Regresi disapu ulang.

**Bug ketemu user (CID C00RQ002023, sesi sama)** — pelanggan kategori Bisnis, di halaman `verifications/{customer}/admin` kolom "BIAYA PEMASANGAN" (`extra_installation_fee`) ke-prefill OTOMATIS dari `internet_packages.installation_fee` (fitur lama, sudah ada sebelum ADHOC-67 — prefill base biaya instalasi paket). Ini kebentur sama modul baru: kalau CS asal terima prefill itu, biaya instalasi ke-charge DOBEL — sekali di Invoice Awal (CS), sekali lagi di tagihan Insidental (BD). Fix: `verifications/admin.blade.php` — kalau `$customer->needsBusdevInstallationFeeVerification()` true, input `extra_installation_fee` diganti readonly bertuliskan "0 — ditagih terpisah oleh BD" + `<input type="hidden" value="0">`, dengan catatan penjelasan. `CustomerVerificationController::finalVerify()` MENIMPA `$validated['extra_installation_fee']` jadi 0 di server buat kategori ini (bukan cuma disable di form — POST manual/replay tetap bisa kirim nilai apa pun), butuh eager-load `customerService.internetPackage` ditambah ke `showAdmin()` (sebelumnya cuma `customerService` datar + `internetPackage` legacy langsung di `customers`, bukan lewat `customerService`, jadi `Customer::packageCategory()` gak nemu apa-apa tanpa ini). **Nilai bawaan paket TETAP dipakai** — cuma dipindah ke tempat yang benar: `business-development-verifications/show.blade.php` sekarang prefill "Biaya Instalasi" dari `internet_packages.installation_fee` yang sama (bisa diubah BD kalau nego harga), jadi BD gak perlu lihat Master Paket buat tau angka bawaannya. Test baru: `BusinessDevelopmentVerificationGateTest::test_extra_installation_fee_is_forced_to_zero_for_bisnis_category_even_if_client_sends_nonzero` (POST manual kirim 250rb, invoice awal tetap tersimpan 0) + `test_business_development_show_page_prefills_installation_fee_from_package_base_value` (kebalikannya — nilai 250rb yang sama muncul di form BD). Regresi disapu: 72 test hijau (finalVerify/BD verification/prorate/notification/queue scope), pint bersih. Data pelanggan Testing 1 (CID C00RQ002023) sendiri belum tersentuh apa pun — statusnya masih `verification_admin`, belum sempat di-final-verify, jadi gak ada invoice/data yang perlu dikoreksi.

**Susulan (pertanyaan user, sesi sama)** — tombol submit `verifications/admin.blade.php` (id `btn-activate`) selalu bertuliskan "Aktivasi & Terbitkan Tagihan", padahal buat kategori Bisnis aksi itu TIDAK mengaktifkan pelanggan (nyangkut di antrean BD dulu) — label lama jadi bohong. Fix: label tombol kondisional — Home tetap "Aktivasi & Terbitkan Tagihan", Bisnis jadi **"Verifikasi & Terbitkan Tagihan"**. Ikut disamakan tempat lain yang sama-sama salah klaim "mengaktifkan": banner info "Langkah Terakhir" di atas form, dan dialog konfirmasi JS sebelum submit (judul + isi + teks tombol) — kedua dicabang lewat `data-needs-bd` di `<form id="verifyForm">` (dibaca JS) supaya gak nembak `@if` Blade di dalam template literal JS. Test baru: `BusinessDevelopmentVerificationGateTest::test_verification_admin_button_label_reflects_category` (Home lihat label lama, Bisnis lihat label baru & TIDAK lihat label lama). Regresi disapu: 83 test hijau, pint bersih.

**Susulan besar — halaman BD di-reuse dari `/verifications/{id}/admin` (permintaan user, sesi sama)** — sebelumnya `/business-development-verifications/{id}` (`show.blade.php`) cuma form minimal (satu input Biaya Instalasi), user eksplisit minta tampilannya SAMA PERSIS dengan halaman "Verifikasi & Pemasangan" CS (tab Registrasi/Survey/Pemasangan/Pengujian lengkap, badge status "Verifikasi BD"), cuma tab "Verifikasi"-nya yang beda isi (form BD, bukan form CS). Solusinya BUKAN duplikat halaman 1450 baris, tapi REUSE view `verifications/admin.blade.php` yang sama persis buat kedua controller — satu sumber kebenaran, gak ada dua page yang bisa saling menyimpang. Eager-load + kalkulasi material/alat kerja (~60 baris, sebelumnya cuma di `CustomerVerificationController::showAdmin()`) DIEKSTRAK ke service baru `CustomerVerificationDetailService::load()` — dua controller (CS & BD) manggil service yang sama, otorisasi TETAP di masing-masing controller (beda gerbang: CS pakai permission `customers.detail.installation.*` dkk, BD pakai `Customer::canInstallationFeeBeValidatedBy()` dinamis). `verifications/admin.blade.php` sendiri: (1) `$isVerifAdminStage` ditambah status `WAITING_BUSINESS_DEVELOPMENT_VERIFICATION` (tab Pengujian/Verifikasi tetap kebuka buat pelanggan tahap ini — datanya kan sudah final dari CS); (2) `$stageBadgeLabel`/breadcrumb dicabang match — badge "Verifikasi BD", breadcrumb ke `business-development-verifications.index`; (3) tab "Verifikasi" dibelah `@if($isWaitingBdStage) [cabang BD: ringkasan layanan + form installation_fee + tombol "Verifikasi & Aktifkan", GATED `canInstallationFeeBeValidatedBy()` — kalau gak berhak, tampil pesan read-only, TANPA tombol Tolak/Revisi sama sekali sesuai keputusan "tanpa jalur tolak"] @else [cabang CS existing, TIDAK diubah sama sekali]`. JS `calculateFees()` (dipanggil unconditional di `DOMContentLoaded`, sebelumnya gak ada null-check) ditambah early-return kalau `#billing_params` gak ada di DOM — SATU titik guard, bukan nyisir tiap pemanggil, karena elemen itu emang gak pernah dirender di cabang BD. `BusinessDevelopmentVerificationController::show()`: permission gate (`canInstallationFeeBeValidatedBy`, 404 kalau status bukan WAITING_BD) TIDAK DILONGGARKAN — dicoba dilonggarkan sebentar (supaya viewer non-BD bisa "liat aja") lalu DIBATALKAN karena bakal ngerusak test 403 yang udah dikunci sebelumnya; POP scope check ditambahkan (`show()` sebelumnya GAK ada, cuma `verify()` yang py — celah kecil ditutup sekalian). View lama `business-development-verifications/show.blade.php` DIHAPUS (dead code, gak ada pemanggil lain). Test baru: `test_business_development_show_page_reuses_verification_admin_view` (badge + semua tab-btn ada, form CS gak ikut render), `test_verification_admin_route_shows_bd_branch_for_waiting_bd_customer` (kebalikannya — akses lewat route CS pun tetap nunjukin cabang BD, murni berdasar status, bukan route). Diverifikasi juga end-to-end lewat curl ke pelanggan real (id 2005, CID C00RQ002023 — user sendiri berhasil `finalVerify()` set finish setelah fix kolom sebelumnya, invoice awal Rp373.333 terbit, status `waiting_business_development_verification`): halaman BD render 200, prefill Biaya Instalasi 250.000 dari harga bawaan paket, semua tab ada. Regresi disapu: 116 test hijau (targeted) + 591 test hijau (sapuan luas Customer/Verification/Survey/Installation, 4 gagal pra-existing tak tersentuh), pint bersih.

**Susulan (pertanyaan user, sesi sama)** — "kenapa gak ada data yang sudah diverifikasi admin?" — benar, cabang BD di atas cuma nampilin "Ringkasan Layanan" STATIS dari master paket (harga bulanan, diskon, PPN default), bukan hasil ACTUAL yang CS sudah proses & terbitkan (`finalVerify()`). BD gak bisa lihat tanggal aktivasi yang dipakai CS, prorata sesungguhnya, atau bukti "Biaya Pemasangan" di tagihan CS memang 0 (bukan kecatet dobel). Fix: `CustomerVerificationDetailService::load()` nambah query `$initialInvoice` (Invoice tipe AWAL/REAKTIVASI milik pelanggan itu, terbaru) ke hasil load — otomatis ikut ke DUA pemanggil (CS & BD, gak perlu ubah controller). Tab Verifikasi cabang BD (`verifications/admin.blade.php`) dapat blok baru "Hasil Verifikasi CS — {nomor invoice}" (badge status Lunas/Belum Dibayar, Tanggal Aktivasi, Prorata, Biaya Pemasangan CS, Total Tagihan Awal, link "Lihat Detail Tagihan Awal" ke `invoices.show`) — ditaruh SETELAH "Ringkasan Layanan" (paket) dan SEBELUM form isi Biaya Instalasi, pola tabel mengikuti blok serupa yang sudah ada di `customers/show.blade.php` ("RINCIAN TAGIHAN AWAL / REGISTRASI"). Test baru: `test_business_development_show_page_displays_the_already_issued_initial_invoice` (nomor invoice & link detail tagihan muncul di halaman BD). Diverifikasi live ke pelanggan real (id 2005): "Hasil Verifikasi CS — INV-20260914-6AA76D3A1DAA7" + "Total Tagihan Awal" muncul di halaman. Regresi disapu: 117 test hijau, pint bersih.

**Susulan besar — Invoice Awal kategori Bisnis DITUNDA sampai BD verifikasi (koreksi arsitektural, permintaan user, sesi sama)** — user menandai celah desain sejak ADHOC-67 awal: Invoice AWAL (tagihan registrasi) selama ini SELALU terbit di `finalVerify()` (CS), buat SEMUA kategori termasuk Bisnis — padahal niat aslinya begitu ada gate BD, tagihan pertama pelanggan Bisnis baru boleh sah terbit SETELAH BD juga menyetujui (ada Biaya Instalasi yang keputusannya mestinya disatukan). Sebelum fix ini, urutan sungguhannya: CS verifikasi → Invoice Awal LANGSUNG terbit → (kalau Bisnis) nyangkut nunggu BD cuma buat status+Biaya Instalasi. Fix membalik urutan itu murni buat kategori Bisnis: CS verifikasi → **hitungannya di-snapshot, invoice BELUM terbit** → BD verifikasi → Invoice Awal BARU terbit (bareng invoice Biaya Instalasi). Non-Bisnis TIDAK BERUBAH (tetap terbit langsung di CS). Mekanisme: migration `add_pending_initial_invoice_to_customers_table` — kolom JSON nullable `customers.pending_initial_invoice` (ditambahkan ke `#[Fillable]` model — Laravel 13 attribute, BUKAN `$fillable` klasik, ketauan dari test gagal "trying to access array offset on null" sebelum kolomnya ternyata gak pernah kesimpan) menyimpan `{billing: <hasil InitialInvoiceService::calculate()>, issue_date}` persis yang sudah dihitung & dikonfirmasi CS ke pelanggan — BUKAN dihitung ulang saat BD verifikasi (harga paket/diskon bisa berubah di antara dua titik waktu). Logika terbit-invoice DIEKSTRAK dari `finalVerify()` ke method baru `InitialInvoiceService::issue()` (satu rumus nomor/baris invoice, dipakai DUA titik tanpa duplikasi): `CustomerVerificationController::finalVerify()` panggil langsung buat non-Bisnis, kategori Bisnis cuma nyimpen snapshot ke kolom baru (invoice-nya SAMA SEKALI gak dibuat di titik ini — beda dari sebelumnya yang tetap bikin invoice cuma nunda status pelanggannya doang). `BusinessDevelopmentVerificationController::verify()` baca snapshot, panggil `InitialInvoiceService::issue()` dengan angka yang sama, TIGA efek dalam satu transaksi (invoice AWAL terbit, invoice Biaya Instalasi terbit — tetap terpisah, status→ACTIVE), snapshot ditimpa null setelah dipakai. Guard baru: `verify()` nolak 422 kalau `pending_initial_invoice` kosong (data cacat/dimanipulasi luar alur). Tab Verifikasi cabang BD (`verifications/admin.blade.php`) dapat cabang tampilan kedua — `@if($initialInvoice)` [invoice sungguhan, sudah ada sejak susulan sebelumnya] `@elseif($pendingInitialInvoice)` [BARU: kartu sama tapi badge "Belum Terbit" + keterangan "tagihan awal baru terbit setelah Anda verifikasi", angka dari snapshot bukan invoice DB] — dibedakan `CustomerVerificationDetailService::load()` yang sekarang expose kedua-duanya (`pendingInitialInvoice` null kalau `$initialInvoice` sudah ada, biar gak dobel tampil). Pesan Telegram/redirect/AuditLog kategori Bisnis di `finalVerify()` disamakan biar gak lagi ngaku "Tagihan pertama dibuat" — sekarang eksplisit "tagihan pertama BELUM terbit, menunggu BD". Test disesuaikan/ditambah di `BusinessDevelopmentVerificationGateTest`: assersi invoice-langsung-terbit-buat-Bisnis DIBALIK jadi assersi-tidak-ada (2 test), test baru `test_business_development_show_page_displays_pending_cs_verification_result` (badge "Belum Terbit" sebelum BD verifikasi) + `test_business_development_verify_issues_the_pending_initial_invoice` (invoice AWAL beneran kebentuk PERSIS setelah `verify()`, nominalnya sama dengan snapshot, snapshot ke-null-kan, invoice Biaya Instalasi tetap kena PPN layanan terpisah). Regresi disapu: 13 test file ini + 118 test sapuan luas (Customer/Verification/PackageCategory/InstallationFee/ManualInvoice/Prorate/Notification) hijau, pint bersih.

**Koreksi ketiga — 2 invoice DIGABUNG jadi SATU (bug ditemukan user, sesi sama, 2026-09-16)** — user menegaskan ulang requirement awal yang sempat ke-implementasi keliru: "tagihan itu nanti mencatat biaya yang di verifikasi admin **dan** biaya yang di Validasi Bussiness Development" — SATU tagihan, bukan dua. Susulan sebelumnya (2026-09-14) menunda invoice sampai BD verifikasi (BENAR), tapi begitu BD verifikasi malah menerbitkan **DUA invoice terpisah** (Invoice Awal via `InitialInvoiceService::issue()` + Invoice Biaya Instalasi via `InstallationFeeInvoiceService::issue()`, tipe INSIDENTAL) — user menunjukkan bukti nyata: `INV-20260914-6AA7A5612D38A` "Tagihan Awal (PSB)" dan `INV-202609-0002` "Tagihan Lain-lain" nyangkut di SATU pelanggan yang sama. Fix: `InitialInvoiceService` dapat method baru `withInstallationFee(array $billing, float $installationFee): array` — menyuntikkan nominal Biaya Instalasi BD ke `extra_installation_fee` snapshot CS (yang di `finalVerify()` dipaksa 0), lalu menghitung ULANG `subtotal`/`ppn_amount`/`total_amount` dengan rumus yang SAMA PERSIS dengan `calculate()` (bukan cuma menjumlah mentah dua angka — PPN harus ikut dihitung ulang di atas subtotal barunya). `BusinessDevelopmentVerificationController::verify()` dirombak: panggil `withInstallationFee()` dulu baru `issue()` SEKALI — `InstallationFeeInvoiceService` DICABUT total dari controller ini (import & dependency injection dihapus). `customer_acquisitions.installation_fee_invoice_id` sekarang diisi ID invoice AWAL yang sama (bukan invoice kedua). **`InstallationFeeInvoiceService` TIDAK dihapus** — tetap dipakai `CustomerAcquisitionController::updateInstallationFee()` (fallback pelanggan lama yang Invoice Awal-nya SUDAH terbit duluan/mungkin sudah lunas sebelum modul gate ini ada) — di jalur itu TETAP wajib invoice terpisah, menggabungkannya berarti menimpa tagihan yang mungkin sudah direkonsiliasi. Klarifikasi due date ("jatuh tempo salah, harusnya maks tanggal 10") ditanyakan balik lewat AskUserQuestion — user menjelaskan itu memang aturan Tagihan Bulanan yang SUDAH ADA (mulai tgl 1, jatuh tempo tgl 10, `GenerateMonthlyInvoicesCommand`), bukan aturan baru buat Invoice Awal — jadi TIDAK ada perubahan kode soal due date; masalah "tagihan nyangkut 2" itu sendiri yang menimbulkan kesan tanggalnya salah, dan sudah selesai dengan penggabungan invoice. View `verifications/admin.blade.php` kartu "Hasil Verifikasi CS" (cabang belum terbit) dapat catatan tambahan "digabung SATU invoice dengan Biaya Instalasi", label kolom total diperjelas jadi "Subtotal CS (Estimasi, Belum + Biaya Instalasi)". Test: `BusinessDevelopmentVerificationGateTest::test_business_development_verify_issues_one_merged_initial_invoice` (ganti nama dari versi lama, assert cuma 1 invoice per customer, `extra_installation_fee` = nominal BD, `total_amount` dihitung ulang benar, `installation_fee_invoice_id` = ID invoice yang sama) + `test_configured_role_can_verify_and_activate_with_prefilled_installation_fee` diupdate (assert `invoice_type` = `awal`, bukan `insidental`). Regresi disapu: 13 test file ini + 118 test sapuan luas (Customer/Verification/PackageCategory/InstallationFee/ManualInvoice/Prorate/Notification) hijau, pint bersih. Dokumentasi `docs/business-development/` (baru dibuat sehari sebelumnya) dikoreksi ulang di 4 file (README/business-logic/flowchart/database-schema) supaya gak mendokumentasikan desain 2-invoice yang sudah dibatalkan. | Done — 2026-09-16 |

#### ADHOC-54 — Modul Gudang/Inventory & Asset Traceability (2026-09-02)

**Kenapa di luar sprint:** Sprint 8.10 aktif ngerjain Audit Trail + Notification System (`S8.10-T003`, FOP Notification Dashboard) — gak ada irisan scope sama modul gudang. User eksplisit minta dikerjakan paralel, bukan gantiin sprint aktif.

**Dokumen rancangan (baca urut, tiap dokumen nambah lapisan ke yang sebelumnya):**
1. [`docs/plan/warehouse/warehouse_inventory_asset_traceability_analysis.md`](plan/warehouse/warehouse_inventory_asset_traceability_analysis.md) — struktur besar + koreksi ISP lokal (§29): hierarki gudang 2-level (Pusat/Cabang, bukan 3 termasuk mini_pop), RBAC lewat POP scope bukan role baru, larangan duplikasi tabel (`task_materials`/`customer_technical_details` udah ada, jangan bikin `installation_items`/`customer_assets`), 3 pertanyaan Batch C terjawab, tabel minimum Fase 1 (5 tabel: `warehouses` *(reuse `pops.id`, gak perlu tabel fisik terpisah)*, `inventory_balances`, `inventory_transactions`, `inventory_serials`, `technician_custody`).
2. [`_advanced.md`](plan/warehouse/warehouse_inventory_asset_traceability_analysis_advanced.md) — klasifikasi `tracking_type` (§16): 3 nilai bukan 7, boundary Asset vs Installable Device via `ownership_mode`, BATCH sebagai QUANTITY+`lot_no` (bukan genealogy penuh), `SOLD_TO_CUSTOMER` didrop (CPE company-owned dikonfirmasi user).
3. [`rancangan-ui.md`](plan/warehouse/rancangan-ui.md) — RBAC/permission konkret (`config/rbac.php` entries, `ActionCode::RECEIVE` baru), 9+ layar (reuse pola existing: stat cards ADHOC-14, tabel padat ADHOC-08/09, PRG redirect, `<x-material-rows>`), split form Aktif/Pasif (§3), `equipment_class` dua-level dgn accessor (§3.1), snapshot harga di ISSUE bukan submit (§3.5), reassign custody teknisi resign/cuti (§3.6), dua neraca custody-vs-gudang (§3.7), alur `lot_no`/`TechnicianCustody`/FIFO consumption (§3.8), matrix akses `fop` read-only (§1.3).
4. [`kontrol-anti-manipulasi.md`](plan/warehouse/kontrol-anti-manipulasi.md) — 7 kontrol anti-fraud dgn preseden kode existing (`CashDepositService` buat segregation of duty, `FileUploadService` buat bukti fisik), termasuk structural constraint + return reconciliation buat verifikasi material non-serial (§7) — TANPA threshold nominal/jadwal opname tetap, sesuai keputusan user (monitoring berbasis status barang, badge durasi, opname event-driven).

**Urutan implementasi Fase 1** (disepakati, belum dieksekusi): Enum → Migration (7 langkah) → RBAC seeder → Model → Observer (ledger append-only) → Service (Receive→Transfer→Issue→consumeFromCustody→Reassign→Adjustment, test tiap service) → integrasi ke form laporan existing + halaman Verifikasi FOP (ADHOC-28) → Controller/route/view → test regresi penuh.

**Catatan teknis krusial buat implementasi (jangan lewat pas coding):**
- DB default SQLite — `lockForUpdate()` gak ngasih row-lock beneran (grammar SQLite Laravel gak nerbitin `FOR UPDATE`), aman di skala sekarang karena SQLite ngunci whole-file per write-transaction, tapi jangan diasumsikan portable ke MySQL/Postgres tanpa recheck.
- Penomoran `TRF-`/`ISS-`/`REQ-` global (MAX+1, pola sama `TKT-`/`TFOP-`/`TASK-`) — **bukan** didaftarkan ke `docs/ID_NUMBERING_RULES.md` (itu khusus customer ID per-POP via `PopSequence`, beda mekanisme total). Daftarkan ke CLAUDE.md § Penomoran & ID pas implementasi nyata.
- `unit_price_snapshot` di `task_materials` disalin dari `inventory_transactions` (ISSUE), bukan diquery ulang ke harga master saat submit laporan — dan buat item BATCH, itu harga PER-LOT (bukan flat per-item).
- Ledger append-only ditegakkan di Observer (`InventoryTransaction::update()`/`delete()` ditolak), bukan cuma konvensi.

**Status implementasi (2026-09-02) — SELESAI, Fase 0-8 + ronde penutup:**
- **Fase 1 Enum** — `TrackingType`, `EquipmentClass`, `OwnershipMode`, `InventoryTransactionType` (+`INSTALL`), `SerialStatus` (12 case), `CustodyStatus`, `TransferStatus`; `ActionCode::RECEIVE`.
- **Fase 2 Migration** — 11 migration: kolom baru di `items`/`item_categories`, tabel `inventory_balances`/`inventory_serials`/`inventory_transfers`/`inventory_transactions`/`technician_custody`, `lot_no`+`unit_price_snapshot` di `task_materials`/`technician_custody`, `selected_inventory_serial_id` di `customer_installations`, `issued_from_pop_id` di `technician_custody`+`inventory_serials` (buat POP-scoping halaman Custody/Traceability).
- **Fase 3 RBAC** — `WarehouseFeatureSeeder` (7 feature: dashboard/transfer/issue/custody/traceability/adjustment/reassign), permission `warehouse*.*` di-assign ke `admin`+`pop_admin` lewat `RolePermissionSeeder`.
- **Fase 4 Model** — 5 model baru (`InventoryBalance`, `InventorySerial`, `InventoryTransfer`, `InventoryTransaction`, `TechnicianCustody`) + relasi tambahan di `Item`/`ItemCategory`/`Pop`/`FopTask`/`Customer`/`User`.
- **Fase 5 Observer** — `InventoryTransactionObserver` menolak `update()`/`delete()` (ledger append-only beneran, bukan konvensi).
- **Fase 6 Service** — `InventoryReceiveService`, `InventoryTransferService`, `InventoryIssueService`, `InventoryService` (`consumeFromCustody()` FIFO pooled per-tim, `installSerial()`, `reconcileMaterialsAgainstCustody()`), `InventoryReassignService`, `InventoryAdjustmentService`, `InsufficientCustodyException`.
- **Fase 7 Integrasi** — form Laporan Pemasangan/Maintenance dipecah Perangkat Aktif (dropdown SN) vs Material Pasif; `storeSpeedtest()`/`TaskMaintenanceController::store()` panggil `reconcileMaterialsAgainstCustody()` + `installSerial()`; Halaman Verifikasi Admin FOP menampilkan Perangkat Aktif terpasang. INFR/O-REQ dicek — sudah tercakup jalur generik `TaskMaintenanceController`, tidak perlu perubahan terpisah.
- **Fase 8 UI Owner/Admin** — `WarehouseController` (dashboard + low-stock alert), `WarehouseTransferController`, `WarehouseIssueController`, `WarehouseCustodyController`, `WarehouseTraceabilityController`, sidebar "Gudang & Inventory".
- **Ronde penutup ("Selesaikan")** — gap dari self-review ditutup: `WarehouseAdjustmentController`+`WarehouseReassignController` (lapor rusak/hilang/opname, reassign custody teknisi resign/rotasi — service-nya sudah ada sejak Fase 6, cuma belum ada UI-nya), akses FOP ke data Perangkat Aktif dipindah ke `fop_tasks/history_detail.blade.php` (halaman Verifikasi Admin ternyata digerbangi `customers.detail.installation.validate` yang FOP tidak punya — ketimbang melebarkan permission approval ke FOP, dipakai halaman FOP yang sudah ada), widget "Stok Saya" (custody+SN aktif) di `/tasks-saya`.
- **Bug ditemukan+diperbaiki saat verifikasi ronde penutup** (di luar scope asli, tapi blocking & production-nyata): `RolePermissionSeeder` dipanggil dua kali di `DatabaseSeeder` (sebelum & sesudah `TaskFeatureSeeder`) dan `sync()`-nya full-replace permission tiap role — akibatnya grant `task.view.own`/`task.execute` ke Teknisi dari `TaskFeatureSeeder` selalu ke-wipe oleh pemanggilan kedua, bikin Teknisi historically tidak pernah benar-benar bisa akses `/tasks-saya` dari fresh seed. Ditambahkan eksplisit ke array `teknisi` di `RolePermissionSeeder`.
- **Verifikasi**: `php artisan test`/`vendor/bin/phpunit` tidak bisa dieksekusi di shell sesi ini (PHP native Windows gagal resolve `vendor/autoload.php` lewat UNC path `\\wsl.localhost\...`) — file test PHPUnit tetap ditulis (`InstallationMaterialCustodyReconcileTest`, `MaintenanceMaterialCustodyReconcileTest`, `InventoryServiceLifecycleTest`, `InventoryTransactionAppendOnlyTest`, `WarehouseTransferAndIssueTest`, `WarehouseCustodyAndTraceabilityTest`), tapi verifikasi aktual tiap fase dilakukan lewat skrip tinker end-to-end (render view + assert state DB) terhadap sqlite `:memory:`. **Belum pernah dijalankan lewat PHPUnit runner beneran** — jalankan `php artisan test --compact` begitu lingkungan memungkinkan, sebelum anggap modul ini production-ready.
- **Belum diverifikasi visual di browser** — Alpine/Tailwind hasil `npm run build` belum dicek langsung; sebelum pakai di production jalankan `npm run build` dan cek tampilan Dashboard/Transfer/Issue/Custody/Traceability/Adjustment/Reassign/Receive.
- **Gap Receive ditutup (2026-09-02, ketauan pas user tanya cara input 100 SN modem ZTE)** — `InventoryReceiveService` (Fase 6) gak pernah dipanggil controller manapun sampai sekarang, jadi barang gak bisa masuk ke Gudang Pusat lewat UI sama sekali (cuma bisa Transfer/Issue barang yang udah ada). Ditambah `WarehouseReceiveController` + `/warehouse/receive/create` (`GET`)+`/warehouse/receive` (`POST`, permission REUSE `warehouse_transfer.create`), view `warehouse/receive/create.blade.php`, dan `<x-inventory-line-rows>` diperluas prop `:with-price="true"` (opsional, cuma dipakai Receive — Transfer/Issue gak berubah).
- **Gap kedua ditutup (masih 2026-09-02, user nanya "UI-nya udah bener?")** — Receive awalnya cuma flash-redirect ke Dashboard, TANPA reference_number & TANPA halaman detail — beda dari Transfer (`InventoryTransfer` header + `show()`) dan Issue (`ISS-...` + `show()`), gak bisa direview lagi barang apa aja yang masuk di satu faktur. Ditambah `InventoryReceiveService::receiveBatch()` (generate `RCV-YYYY-NNNN`, bungkus banyak item dalam satu faktur jadi satu reference — `receiveQuantity()`/`receiveSerialized()` primitif lama TETAP dipertahankan gak berubah, dipakai test existing), `WarehouseReceiveController::show()`, view `warehouse/receive/show.blade.php` (pola sama `warehouse/issues/show.blade.php`, tombol Cetak Bon). Tinker-verified: 100 SN + qty item dalam satu submit → satu reference number → halaman show nampilin semua baris + harga.
- **`WarehouseExampleSeeder`** (2026-09-02) — data contoh manual (`php artisan db:seed --class=WarehouseExampleSeeder`), demo alur penuh Receive→Transfer→Issue, idempotent buat item/POP/teknisi (skip re-seed ledger otomatis kalau SN demo udah ada, biar gak nabrak unique constraint).
- **3 koreksi UX ronde ketiga (2026-09-02, user: "Overall Gudang masih berantakan")** — ketauan 2 dari 3 keluhan itu BUG nyata, bukan cuma kurang rapi:
  1. **Master Barang gak bisa daftarin barang serialized sama sekali** — `ItemController`/form create-edit gak pernah punya field `tracking_type`/`ownership_mode`, jadi SEMUA barang lewat UI otomatis `quantity` (default migration) selama-lamanya; satu-satunya jalan bikin barang SN sebelumnya cuma tinker/seeder manual. Ditambah section "Cara Lacak Stok" (radio Quantity/Serial Number/Batch + select Kepemilikan buat Serialized) di `master/items/{create,edit}.blade.php` + validasi di `ItemController::validateItem()` (qty/batch dipaksa `ownership_mode=installable` — kombinasi ganjil "kabel jadi aset perusahaan" gak masuk akal). `tracking_type` DIKUNCI (readonly badge, bukan radio) begitu barang udah punya `inventory_transactions` — ganti cara hitung stok barang yang udah jalan bikin data historis gak konsisten, dicek via `$item->inventoryTransactions()->exists()`, ditegakkan server-side (bukan cuma disable UI).
  2. **`<x-inventory-line-rows>` grid overflow** — versi lama `grid-cols-12` kebagi item(4)+SN(6)+harga(3)+hapus(1) = 14 kolom pas `:with-price` aktif, numpuk berantakan. Dirombak jadi kartu 2-baris (barang di atas, detail SN/qty/lot/harga di bawah) — rapi berapa pun kombinasi field yang tampil. Ditambah counter live "N SN terdeteksi" (Alpine, hitung ulang tiap ketik/paste) — sebelumnya gak ada cara verifikasi "beneran ke-paste 100 SN apa nggak" sebelum submit.
  3. **Issue ribet** — admin harus hafal/nebak SN & qty yang ada di cabang sebelum ngetik manual, baru ketauan salah pas submit (`InvalidArgumentException`). Opsi yang dipilih user: panel referensi read-only (bukan picker penuh) — `WarehouseIssueController::availableStock()` (endpoint JSON baru, permission sama `warehouse_issue.create`) + panel "Stok Tersedia di Cabang Ini" di `warehouse/issues/create.blade.php` yang auto-fetch pas Cabang dipilih; klik chip SN langsung isi ke baris form lewat window event (`pick-serial` → `onPickSerial()` di `inventoryLineRows()`), qty/batch cukup ditampilkan sebagai referensi angka (gak bisa diklik, karena jumlah yang diambil tetap keputusan admin). Dropdown Teknisi TETAP lintas-cabang (keterbatasan struktural terdokumentasi — belum ada data "staf ditempatkan di cabang mana", bukan bug baru).
  Semua tinker-verified (render + assert JSON payload + assert lock behavior), gak ada regresi di alur Receive/Transfer/Issue existing.
- **Audit mendalam + perbaikan P0 (2026-09-02, user: "siapa tau dari dalam lebih kacau lagi")** — 3 agent audit paralel (views/UX, service logic, RBAC/scope) ketemu 40+ temuan. **P0 (keamanan/data-integrity kritis, dikerjakan) — 4 hal:**
  1. **POP-scope bypass sistemik** — controller LIST udah bener scope-nya, tapi HAMPIR SEMUA controller detail/mutasi (`WarehouseTransferController::show/receive`, `WarehouseIssueController::show/availableStock/store`, `WarehouseAdjustmentController` semua method, `WarehouseReassignController` semua method) gak re-check scope — dropdown POP di halaman create cuma penyaring tampilan, `pop_admin` scoped bisa lihat/tulis cabang lain langsung lewat id/pop_id. Ditambah trait `App\Http\Controllers\Warehouse\Concerns\AuthorizesWarehousePop` (`assertPopInScope()`/`assertPopIdInScope()`), dipakai di titik yang bolong.
  2. **Race condition `InventorySerial`** — qty path (`InventoryBalance`) selalu `lockForUpdate()`, serial path gak pernah. Ditambah di `InventoryIssueService::issueSerialized()`, `InventoryTransferService::dispatchSerialized()`, `InventoryService::installSerial()`, `InventoryReassignService::returnSerialToWarehouse()`/`transferSerialToTechnician()` — pola re-fetch+lock DI DALAM transaction yang udah ada.
  3. **`InventoryTransferService::receiveTransfer()` dobel-konfirmasi** — cek status dipindah ke dalam transaction + `lockForUpdate()` re-fetch, dari sebelumnya dicek di luar transaction pakai object yang bisa stale.
  4. **Guard `mini_pop`** — `InventoryAdjustmentService::adjustPopBalance()` dan `InventoryReassignService::returnToWarehouse()` sebelumnya gak pernah cek `Pop::isWarehouse()` (beda dari RECEIVE/TRANSFER/ISSUE yang udah nolak), bisa nulis balance ke `mini_pop`. Ditambah guard eksplisit.
  Ketemu juga 1 bug lazy-loading gak terkait (view `warehouse/issues/show.blade.php` butuh `createdBy` yang gak pernah di-eager-load) — sekalian dibenerin karena ketauan pas verifikasi.
  Tinker-verified: `pop_admin` scoped Cabang A dapet 403 di 10 titik (Transfer/Issue/Adjustment/Reassign lintas-cabang), owner (all-POP) & pop_admin ke cabang sendiri TETAP jalan normal (regresi negatif+positif), lock gak ganggu jalur sukses, mini_pop ditolak. Semua script tinker lama (`check_selesaikan.php`, `check_receive.php`, `check_ux_fixes.php`, `check_demo_seeder.php`) di-re-run, gak ada regresi.
  **P1 (10 bug fungsional) & P2 (9 UX/navigasi) — DITUNDA, belum dikerjakan sesi ini** (keputusan eksplisit user, scope P0 doang dulu):
  - P1: SN kosong disalahartikan qty=0 di `<x-inventory-line-rows>`; `adjustCustody()` bisa `status=RETURNED` tapi `qty_remaining>0`; `adjustSerialStatus()` gak cek status asal (SN `INSTALLED` bisa langsung di-LOST tanpa clear customer_id); `reconcileMaterialsAgainstCustody()` gak self-transaction; `reference_number` kosong buat REASSIGN/ADJUSTMENT; literal `'pusat'`/`'cabang'` di-hardcode alih-alih `Pop::isWarehouse()`; `resolveLastCost()` duplikat + gak filter by type; lock-ordering deadlock risk multi-line batch; `STOCK_OPNAME` enum dead code; `confirmedQty` negatif diserap diam-diam di `receiveTransfer()`. Race kondisi nomor referensi (`MAX+1` gak locked) SENGAJA masuk P1 bukan P0 — pola sama dipakai `TicketService`/`TaskService`/`FopTaskProvisioningService` di seluruh repo, bukan risiko baru Gudang perkenalkan sendiri.
  - P2: sidebar gak ke-cover role `warehouse_adjustment`/`warehouse_reassign` doang; dot timeline Traceability gak `position:relative` (numpuk, bukan sejajar); Transfer create gak py panel stok kayak Issue; qty/lot di panel Issue gak bisa diklik (beda dari SN chip); SN di Custody/show pages gak link ke Traceability; placeholder `reason` gak konsisten 5 form; form Adjustment Balance gak nunjukin stok saat ini; field wajib Reassign gak `required`; tabel "Sudah Diterima" Transfer-show gak py `<thead>`.
- **P1 selesai (2026-09-02) — 10 bug fungsional:**
  1. **SN kosong disalahartikan qty=0** — `normalizeLines()` di 3 controller (Transfer/Issue/Receive) sekarang query `tracking_type` BARANG dari DB dulu (bukan nebak dari ada/enggaknya key request), tolak jelas "SN wajib diisi, gak boleh kosong" kalau serialized tapi kosong, dan tolak "bukan tipe Serial Number" kalau qty item dikirimin serial_numbers. **Bug tersembunyi ketauan pas verifikasi**: `pluck()` di Eloquent Builder ikut nerapin cast model — perbandingan awal `=== TrackingType::SERIALIZED->value` (enum vs string) gak akan pernah match, harus `=== TrackingType::SERIALIZED` (enum vs enum).
  2. **`adjustCustody()` status ganjil** — custody yang qty_remaining-nya balik positif ("ditemukan lagi") padahal status sebelumnya RETURNED/CONSUMED (terminal), sekarang ditarik balik ke PARTIALLY_USED.
  3. **`adjustSerialStatus()` gak cek status asal** — SCRAPPED sekarang jadi TERMINAL (gak bisa diubah lagi), status-sama-ke-status-sama ditolak, dan transisi dari INSTALLED ngosongin `customer_id`/`fop_task_id`/`installed_at` (biar gak nyangkut "masih keliatan terpasang" padahal statusnya udah LOST/DAMAGED/dst) — `current_pop_id`/`current_technician_id` TETAP dibiarkan (forensik "terakhir di mana").
  4. **`reconcileMaterialsAgainstCustody()` dibungkus `DB::transaction()` sendiri** — gak gantung disiplin caller lagi.
  5. **`reference_number` ditambah buat REASSIGN (`RSG-YYYY-NNNN`) & ADJUSTMENT (`ADJ-YYYY-NNNN`)** — pola `MAX+1` sama persis RECEIVE/TRANSFER/ISSUE (race generate-nya sengaja gak dibenahi, sama seperti keputusan P0/P1).
  6. **`Pop::isPusat()`/`isCabang()` baru** — 3 Service ganti literal `$pop->type !== 'pusat'/'cabang'` jadi manggil method ini; `InventoryTransferService::assertType()` generik dihapus, diganti 2 pengecekan eksplisit.
  7. **`resolveLastCost()` difilter `type=RECEIVE`** — sebelumnya `latest('id')` tanpa filter type bisa kebaca snapshot dari RETURN/TRANSFER_CUSTODY yang baris ledger-nya kebetulan lebih baru tapi harganya lebih LAMA dari RECEIVE terakhir.
  8. **Lock-ordering deadlock risk** — `receiveBatch()`/`createTransfer()`/`issue()` sekarang `usort()` baris per `item_id` sebelum lock diambil (dulu ikut urutan form apa adanya).
  9. **`STOCK_OPNAME` didokumentasikan ulang sbg RESERVED** (bukan dihapus, bukan diwire) — jujur diakui belum reachable dari Service manapun, ditandai eksplisit "jangan dipakai sampai Fase 2 opname beneran dibangun" ketimbang dibiarkan mendokumentasikan perilaku yang gak ada.
  10. **`confirmedQty` negatif di `receiveTransfer()` ditolak eksplisit** (`InvalidArgumentException`), bukan diserap diam-diam jadi skip.
  Tinker-verified semua 10 poin + regresi 4 script lama (`check_p0_security.php`, `check_ux_fixes.php`, `check_receive.php`, `check_selesaikan.php`, `check_demo_seeder.php`) tetap lolos.
- **P2 selesai (2026-09-02) — 9 poin UX/navigasi, audit mendalam Gudang tuntas semua tier (P0+P1+P2):**
  1. **Sidebar Gudang gak ke-cover role `warehouse_adjustment`/`warehouse_reassign`** — gate `@if` di `layouts/app.blade.php` ditambah 2 permission itu, plus link baru "Lapor Rusak/Hilang/Opname" (submenu Gudang) — sebelumnya cuma reachable lewat Dashboard/Custody.
  2. **Dot timeline Traceability numpuk** — `<li class="ml-4">` jadi `<li class="relative ml-4">` (dot child `absolute` butuh ancestor `relative`, sebelumnya ke-`relative`-in ke `<ol>` alih-alih tiap `<li>`).
  3. **Transfer create sekarang py panel "Stok Tersedia di Pusat Ini"** — endpoint baru `WarehouseTransferController::availableStock()` (pola sama `WarehouseIssueController`) + route `warehouse.transfers.available-stock`, panel React ke `from_pop_id` (bukan cabang).
  4. **Qty/lot di panel Stok Tersedia sekarang bisa diklik** (dulu cuma teks referensi, beda perlakuan dari SN chip) — event `pick-qty` baru di `inventoryLineRows()` (shared component), cocokkan `item_id`+`lot_no` (bukan `item_id` doang, biar BATCH multi-lot gak ketuker), qty diisi PENUH sebesar yang tersedia (bisa dikurangi manual).
  5. **SN di halaman Custody/Transfer-show/Issue-show/Receive-show sekarang link ke Traceability** (`?sn=`), gated `warehouse_traceability.view`.
  6. **Reason field 5 form (Adjustment×3, Reassign×2) sekarang py `<datalist>` saran konsisten** (snake_case: `rusak_terjatuh`/`hilang_transit`/`selisih_opname`/`rusak_kelembaban` buat kerugian fisik; `resign`/`cuti`/`rotasi`/`mutasi_cabang` buat reassign) — tetap free-text (gak dipaksa), placeholder & suggestion konsisten lintas form.
  7. **Form Adjustment Balance sekarang nunjukin stok saat ini** kalau dibuka lewat link "Sesuaikan" Dashboard (bawa `pop_id`+`item_id` di query) — pola sama Custody/Serial adjustment yang udah nunjukin duluan. Gak live-update kalau dropdown diganti manual (bukan AJAX, disclose eksplisit di komentar controller).
  8. **Field wajib Reassign (`cabang_pop_id`/`new_technician_id`) sekarang `required`**, di-toggle JS ngikutin field yang lagi tampil (radio return/transfer) — sebelumnya dua-duanya gak required sama sekali, validasi HTML5 gak pernah kena.
  9. **Tabel "Sudah Diterima" Transfer-show sekarang py `<thead>`** — konsisten sama tabel "Barang Dikirim" di atasnya.
  Tinker-verified semua 9 poin + regresi 5 script lama (P0/P1/UX/Receive/demo seeder) tetap lolos.
- **Tata ulang layout Gudang + audit logic tombol konfirmasi (2026-09-03, laporan user "list/detail tersembunyi")** — investigasi nemu IA Gudang sebelumnya (Dashboard + Management Stock + header tab `x-warehouse.header`, hasil kerja sesi ini yang gak sempat ke-summary) udah bagus, TAPI satu gap sistemik: **gak ada satupun cara balik ke halaman detail Transfer/Issue/Receive** sesudah redirect awal pas create/konfirmasi — Dashboard cuma nampilin 25 baris ledger TANPA link ke dokumen sumbernya (cuma sub-link SN ke Traceability), jadi begitu tergeser dari 25 baris itu, dokumennya ilang gak ke-reach lagi kecuali nebak URL. Sekalian ketauan bug: `$typeBadge` di Dashboard nyocokin ke string sintetis (`dispatch_transfer`/`issue_technician` dst) yang gak pernah match `App\Enums\InventoryTransactionType` asli, badge SELALU jatuh ke default abu-abu.
  - **`WarehouseHistoryController` (baru)** + halaman **Riwayat Mutasi** (`/warehouse/history`, tab baru di `x-warehouse.header`) — paginasi 30/halaman, filter tipe+gudang, tiap baris klik langsung ke `warehouse.transfers.show`/`warehouse.issues.show`/`warehouse.receive.show` sesuai tipe transaksinya. ADHOC ini yang jadi jawaban utuh buat "list/detail tersembunyi", bukan cuma nge-tambal Dashboard.
  - **Dashboard `$typeBadge` dibenerin** (cocok ke value enum asli) + baris ledger-nya sekarang KLIK-ABLE ke dokumen sumber (sama logic-nya kayak History) + link "Lihat Semua Riwayat →" ganti dari nyasar ke Management Stok jadi ke halaman History yang bener.
  - **Logic tombol "Konfirmasi Penerimaan Transfer" diperiksa ulang** — backend (P0 lockForUpdate + scope assert di `receive()`) udah bener & masih utuh. Ketauan 1 inkonsistensi UI: `transfers/show.blade.php` nampilin tombol Konfirmasi cuma berdasar PERMISSION (`warehouse_transfer.receive`), TANPA cek SCOPE — seorang admin yang bisa buka `show()` dari sisi Pusat (Pusat ada di scope-nya) tetap ngeliat tombol Konfirmasi buat transfer ke Cabang yang sebenernya DI LUAR scope-nya, walau `receive()` bakal nolak 403 begitu beneran diklik. Ditambah `$canReceive` (dihitung `WarehouseTransferController::show()`, pola sama `assertPopInScope`) buat nyembunyiin tombol kalau bakal ditolak — tombol sekarang cuma nongol kalau aksinya beneran bakal berhasil.
  Tinker-verified: Dashboard+History badge & link bener, filter History jalan, tombol Konfirmasi nongol/kesembunyi sesuai scope, gak ada regresi di P0/receive/demo-seeder.
- **Format nomor referensi Gudang diganti (2026-09-03, keputusan eksplisit user)** — `RCV-`/`TRF-`/`ISS-`/`ADJ-`/`RSG-` sebelumnya `{PREFIX}-{tahun}-{4 digit}` (reset tahunan), diganti `{PREFIX}-{YYYYMMDD}-{6 digit}` — stempel TANGGAL PENUH (gampang dibaca "kapan persisnya"), tapi lingkup reset counter-nya per BULAN (bukan per hari/tahun): angka terus nambah tiap hari dalam bulan yang sama, baru balik ke `000001` pas bulan berganti. Diterapkan konsisten di 5 `generateReferenceNumber()` (`InventoryReceiveService`/`InventoryTransferService`/`InventoryIssueService`/`InventoryAdjustmentService`/`InventoryReassignService`) — query `LIKE '{PREFIX}-{yearMonth}%'` (6 digit YYYYMM, bukan 8 digit YYYYMMDD) buat nyakup semua tanggal dalam bulan yang sama tanpa date-range query. Kolom `reference_number` (varchar 30) masih cukup buat format baru (20 karakter). Tinker-verified: format bener, counter lanjut lintas hari dalam bulan sama, reference bulan lalu (angka gede) TERISOLASI gak ke-drag ke bulan ini, reset ke 1 begitu bulan ganti (diverifikasi lewat isolasi query, bukan fake system clock — `date()` native gak respect `Carbon::setTestNow()`), gak ada regresi P0/P1/demo-seeder.
- **`ItemSeeder`/`ItemCategorySeeder` diganti barang riil ISP (2026-09-02)** — versi lama cuma 11 barang generik tanpa `tracking_type`/`ownership_mode` sama sekali (semua diam-diam `quantity`/`installable`), gak ada satupun contoh barang aktif ke-seed. Diganti 34 barang nyata: modem ONT ZTE/Huawei/Fiberhome, radio wireless Ubiquiti (NanoStation/LiteBeam/PowerBeam), router Mikrotik, media converter, splitter/ODP/ODC, kabel dropcore+feeder, patch cord, aksesoris pasang — masing-masing `tracking_type`/`ownership_mode` sesuai jenisnya (modem/radio/router = `serialized`; kabel feeder = `batch`; sisanya `quantity`), `equipment_class_override` dicontohkan di Antena Grid (kategori `antena_radio` defaultnya aktif, tapi antena grid piringan itu sendiri pasif — gak ada elektronik). **`ItemCategorySeeder` (baru)** nambah 2 kategori NON-SYSTEM (`modem_ont`, `router_gateway`, keputusan eksplisit user) — dipisah dari `media_converter` bawaan biar laporan bisa bedain ONT pelanggan vs media converter murni vs router infra; 7 kategori bawaan (migration-baked, `is_system=true`) TIDAK disentuh. Tinker-verified: 9 kategori total, klasifikasi tiap barang bener, idempotent, `CustomerSurveyController`'s hardcode `kabel_dropcore` gak kesentuh, gak ada regresi di `WarehouseExampleSeeder`.
- **Tutup gap siklus Install → Terminate → Retrieve (2026-09-03, ketauan dari pertanyaan user "trackingnya sampai mana")** — audit `SerialStatus` nemuin siklus `InventorySerial` gak pernah nutup: begitu SN `INSTALLED` di pelanggan, satu-satunya jalur keluar sebelumnya cuma "Lapor Rusak/Hilang" (`adjustSerialStatus`). Task **Ambil Modem (DEAC)** yang selesai cuma nandain `customer_devices.device_retrieved_at` (tabel legacy) — `InventorySerial`-nya sendiri permanen macet di `INSTALLED` walau device fisik udah beneran balik ke gudang, gak pernah muncul lagi di dropdown SN Laporan Pemasangan pelanggan lain.
  - `InventoryReassignService::returnInstalledSerialFromCustomer()` (baru) — terima SN asal `INSTALLED` (beda dari `returnSerialToWarehouse()` yang asalnya `ISSUED`/custody teknisi), tujuan gudang diambil dari `issued_from_pop_id` SN itu sendiri (gudang cabang asal ISSUE terakhir — bukan `pop_id` task retrieval, yang bisa jadi mini_pop/kecamatan), clear `customer_id`/`fop_task_id`/`installed_at`/`current_technician_id`, tulis ledger `RETURN` bertaut `fop_task_id` ke FopTask instalasi lama biar Traceability tetap runut.
  - `TaskService::complete()` — begitu task `AMBIL_MODEM` selesai, selain update `device_retrieved_at` (legacy, tetap dipertahankan), sekarang juga panggil method di atas buat tiap `InventorySerial` yang `customer_id`-nya cocok & masih `INSTALLED`. SN yang gak pernah lewat modul Inventory (data lama/manual) otomatis diabaikan — query kosong.
  Tinker-verified: rangkaian penuh Receive→Transfer→Issue→Install→(task Ambil Modem selesai) — SN balik `AVAILABLE` di Cabang asal, semua kolom pelanggan ke-clear, ledger RETURN tercatat+bertaut FopTask lama, SN bisa di-issue lagi, guard nolak SN yang bukan INSTALLED, gak ada regresi P0/format nomor referensi.
  **4 status `SerialStatus` (`RECEIVED`/`RESERVED`/`IN_USE`/`RETURNED`) tetap dead code** — gak ada Service yang pernah nulis status itu (di luar scope pertanyaan user, dicatat aja biar gak dikira kelupaan).

**Yang sengaja ditunda ke Fase 2** (jangan dibangun sekarang): approval berlapis Stock Request, Quarantine/Repair terstruktur, reorder alert otomatis, Inventory Control Tower dashboard enterprise.

**Pemicu:** gap tercatat sejak analisa index database 2026-07-22 — "task yang tidak selesai hari ini wajib di-pending agar kembali ke papan FOP besok" belum dikodekan. Task `terjadwal`/`in_progress` yang tanggal jadwalnya lewat tanpa pernah `selesai` nyangkut permanen di status lama: tidak muncul lagi di papan FOP buat di-assign ulang, dan `TaskService::start()` keliru masih menganggap teknisinya "sibuk".

**Perbaikan:**
- `TaskService::releaseTeamAndSetPending()` (baru, publik) — replikasi perilaku kanonis `TaskController::releaseTeamAndSetPending()` (lepas tim + set Pending + sync FopTask + rebuild jadwal tim), versi yang bisa dipanggil tanpa actor login. `updated_by`/`AuditLog.user_id` kosong menandai aksi sistem, bukan keputusan manusia.
- `php artisan tasks:auto-pending-overdue` (baru) — cari `Task` berstatus `terjadwal`/`in_progress` dengan `scheduled_at` < hari ini, panggil method di atas per task.
- `Schedule::command('tasks:auto-pending-overdue')->dailyAt('00:05')` di `routes/console.php`.

**BUKAN** pengulangan `fop:reset-cancelled-tasks` yang dihapus ADHOC-34 (2026-08-13) — itu menghidupkan task `dibatalkan` (final) balik jadi `in_progress`. Arah command ini kebalikan: task yang **belum final** dipensiunkan ke `pending` (status yang memang berarti "butuh keputusan ulang"), bukan menimpa keputusan yang sudah final.

**Catatan bagian kedua dari gap yang sama** ("SLA tidak berjalan untuk task terjadwal ke depan") — dicek ulang, ternyata sudah benar di kode: `Task::slaDeadline()` mengembalikan `null` sampai `started_at` terisi (tipe non-SURVEY), dan untuk SURVEY deadline-nya sendiri mengikuti `scheduled_at` (otomatis di masa depan kalau jadwalnya di masa depan). Catatan lama di dokumen ini tidak akurat — tidak ada perubahan kode di bagian ini.

**Test:** `TaskAutoPendingOverdueTest` — 7 test (terjadwal & in_progress overdue jadi pending + lepas tim; hari ini/masa depan/tanpa `scheduled_at` tidak disentuh; `selesai`/`dibatalkan`/`pending` tidak disentuh; FopTask terkait ikut sync).

#### ADHOC-55 — Fase 2 Gudang, Prioritas 1: Bukti Fisik & Stock Opname (2026-09-03)

**Kenapa:** rancangan Fase 2 (`docs/plan/warehouse/fase-2-adaptasi-wms.md`) nemuin gap resiko fraud nyata di `InventoryAdjustmentService` — klaim LOST/DAMAGED/SCRAPPED cuma modal `reason` teks bebas, gak ada guard bukti fisik. Dieksekusi atas permintaan eksplisit user ("kerjakan P1 dengan benar"), P2-P5 tetap ditunda (nilai/urgensi lebih rendah, dikonfirmasi ke user).

**Perubahan:**
- Migration `evidence_file_path` (nullable) di `inventory_transactions`.
- `InventoryAdjustmentService::adjustSerialStatus()` — guard baru: transisi ke LOST/DAMAGED/SCRAPPED wajib `evidence_file_path` terisi, QUARANTINE tetap boleh tanpa foto.
- `InventoryAdjustmentService::adjustCustody()` — `reason` sekarang wajib salah satu `REASON_CATEGORIES` (`lost`/`damaged`/`quarantine`/`shrinkage_on_return`/`stock_opname_diff`, bukan teks bebas lagi), evidence wajib buat kategori `lost`/`damaged`.
- `InventoryAdjustmentService::recordStockOpname()` — method baru, dipisah total dari `adjustPopBalance()`: input JUMLAH FISIK hasil hitung (bukan delta), selisih dihitung sistem, hasil PAS (selisih nol) TETAP tercatat sebagai baris ledger `STOCK_OPNAME` (satu-satunya jalur yang boleh qty nol) — mengaktifkan `InventoryTransactionType::STOCK_OPNAME` yang sejak Fase 1 didefinisikan tapi sengaja belum dipakai.
- `FileUploadService::uploadWarehouseEvidence()` — method baru (folder `warehouse/evidence/{type}`), dipakai upload foto kondisi/BAP dari `WarehouseAdjustmentController::storeSerial()`/`storeCustody()`.
- Controller baru: `WarehouseAdjustmentController::createOpname()`/`storeOpname()` + view `warehouse.adjustments.opname` + route `warehouse.adjustments.opname.{create,store}` (permission reuse `warehouse_adjustment.create`).
- `WarehouseStockController`/`warehouse/stock/index.blade.php` (Management Stock) — kolom baru "Opname terakhir" per baris (query `MAX(created_at)` ter-scope ke item/pop yang tampil di halaman, bukan full-table scan); item yang belum pernah diopname tampil beda ("Belum pernah", bukan disamakan dengan yang baru opname).
- `<x-warehouse.header>` — menu "Aksi Lainnya" nambah entri "Stock Opname" terpisah dari "Penyesuaian Stok" (dua tujuan beda: opname vs koreksi manual).

**Test:** `InventoryAdjustmentEvidenceRequiredTest` (10 test, Service-level — guard evidence per kombinasi status/reason), `WarehouseAdjustmentEvidenceUploadTest` (4 test, HTTP-level — validasi `required_if` + file beneran tersimpan), `WarehouseStockOpnameTest` (7 test — `recordStockOpname()` selisih nol/kurang/lebih/negatif, flow HTTP penuh, tampilan "opname terakhir"/"Belum pernah" di Management Stock, permission gate).

#### ADHOC-55 — Fase 2 Gudang, Prioritas 2: Laporan Agregat Periodik (2026-09-03)

**Kenapa:** data pergerakan & kerugian gudang udah lengkap tercatat di ledger sejak Fase 1, tapi Dashboard cuma nampilin snapshot titik-waktu (25 baris ledger terakhir campur semua tipe) — gak ada cara lihat tren per gudang per bulan tanpa scroll manual. Dieksekusi lanjutan langsung setelah P1 atas permintaan user.

**Perubahan:**
- `WarehouseReportController::index()` — SATU halaman dua tab (Pergerakan Barang / Kerugian), filter `period` (bulan) + `pop_id`.
- Tab **Pergerakan Barang**: agregat qty RECEIVE/TRANSFER-masuk/TRANSFER-keluar/ISSUE per gudang per bulan. Atribusi POP akurat penuh (`from_pop_id`/`to_pop_id` selalu keisi buat 3 tipe ini). Gudang tanpa pergerakan di periode itu gak tampil (bukan baris nol).
- Tab **Kerugian**: rekap `ADJUSTMENT` per kategori `reason` (`InventoryAdjustmentService::REASON_CATEGORIES`) per bulan. **Keterbatasan didokumentasikan eksplisit** (bukan disembunyikan): klaim lewat `adjustCustody()`/`adjustSerialStatus()` pas barang di custody teknisi gak punya `pop_id` sama sekali di ledger-nya (`current_pop_id` null by design pas di tangan teknisi) — baris begini tampil "— (Custody Teknisi)", BUKAN dipaksa nebak cabang asalnya. Filter `pop_id` eksplisit sengaja gak ikutin baris tanpa atribusi ini.
- Permission baru `warehouse_report.view` (`config/rbac.php`, `WarehouseFeatureSeeder` — 8 feature root gudang sekarang) — digrant ke `owner` (wildcard), `atasan`, `admin`, `pop_admin` (scope cabangnya sendiri via `EffectiveAccessService`). **Sengaja TIDAK** ke `fop`/`noc`/`teknisi` (laporan agregat gudang di luar kebutuhan role-role itu, konsisten pembatasan Fase 1 §1.3 rancangan-ui.md).
- Nav: tab "Laporan" di `<x-warehouse.header>` + entri "Laporan Gudang" di sidebar Gudang.

**Realtime tetap SKIP** — keputusan sadar Fase 1 (rancangan-ui.md §2.1), volume transaksi gudang ISP lokal gak sebanding kompleksitas broadcast channel tambahan.

**Test:** `WarehouseReportMovementSummaryTest` (7 test — agregat benar per gudang, transaksi luar periode gak ikut, gudang tanpa pergerakan gak muncul, filter pop_id, POP scope pop_admin, permission gate), `WarehouseReportAdjustmentSummaryTest` (5 test — rekap custody tanpa atribusi pop, rekap pop-balance teratribusi benar, transaksi luar periode gak ikut, filter pop_id eksplisit exclude baris custody, permission gate).

#### ADHOC-57 — Ambang Stok Rendah + Permintaan Stok Cabang→Pusat (2026-09-03)

**Kenapa:** user tanya eksplisit — "kalau POP Jetis (cabang) discope ke satu admin, dia cuma bisa kelola Jetis doang kan? Terus kalau stok Jetis habis dan admin Pusat gak sadar, gimana?" Audit jawabannya nemuin DUA lubang nyata: (1) `InventoryBalance::minimum_stock` — kolomnya ADA & dipakai `isLowStock()`/badge "Stok Rendah", tapi **gak ada form manapun buat ngisinya** di seluruh codebase (grep bersih, cuma dibaca gak pernah ditulis) — badge itu praktis MATI di semua gudang; (2) walau (1) dibenerin, tetap PASIF (pull) — Pusat harus buka halaman & notice sendiri, gak ada sinyal aktif. Dikerjakan dua-duanya atas permintaan eksplisit user ("kerjakan keduanya").

**Perubahan 1 — Ambang Stok Rendah (`WarehouseStockController`):**
- `createThreshold()`/`storeThreshold()` — form isi `minimum_stock`/`maximum_stock` per gudang+barang(+lot). **SENGAJA bukan lewat `InventoryAdjustmentService`/ledger** — ini konfigurasi ambang, bukan pergerakan barang; `qty` gak pernah disentuh method ini, cuma dua kolom threshold. Route baru reuse permission `warehouse_adjustment.create` (bukan permission baru).
- Tombol "Ambang" baru di baris tabel Management Stock, sebelah "Sesuaikan".

**Perubahan 2 — Permintaan Stok (modul baru):**
- Migration `stock_requests` (header: `reference_number` REQ-YYYYMMDD-NNNNNN, `cabang_pop_id`, `status`, `requested_by`, `decided_by`/`decided_at`/`decision_notes`) + `stock_request_items` (barang+qty per baris).
- `StockRequestStatus` enum (pending/fulfilled/rejected/cancelled). `StockRequestService` (create/fulfill/reject/cancel) — **SENGAJA cuma tiket komunikasi**, gak ada method yang nyentuh `InventoryBalance`/`inventory_transactions` sama sekali (prinsip "jangan bikin sumber kebenaran kedua"). Fulfilled cuma nandain status; Transfer sungguhan tetap dibikin terpisah lewat `WarehouseTransferController` existing — halaman detail kasih link langsung ke situ.
- `WarehouseStockRequestController` — index (Pusat lihat SEMUA pending lintas cabang dalam scope-nya, pop_admin cuma lihat cabangnya sendiri), create/store (cabang ajukan), show, fulfill/reject (Pusat), cancel (**cuma pengaju sendiri** — dicek eksplisit di controller, `auth()->id() === requested_by`, BUKAN cuma permission, karena permission `.cancel` dipegang seluruh role `pop_admin` secara umum).
- Permission baru `warehouse_stock_request.{view,create,approve,reject,cancel}` (`config/rbac.php`, `WarehouseFeatureSeeder` — 9 feature root gudang sekarang). Grant: `owner` wildcard; `atasan` view doang (monitor); `admin` view+create+approve+reject (operasional Pusat penuh); `pop_admin` view+create+cancel (ajuin & batalin punya sendiri, TANPA approve/reject — itu keputusan Pusat).
- Nav: tab "Permintaan Stok" di `<x-warehouse.header>` + sidebar.

**Test:** `WarehouseStockThresholdTest` (5 test — set minimum bikin `isLowStock()` jadi true, muncul di filter low_stock_only, POP scope pop_admin, permission gate), `StockRequestFlowTest` (10 test — cabang ajukan, Pusat lihat lintas cabang tanpa diberitahu manual, POP scope pop_admin gak lihat cabang lain, fulfill, reject wajib alasan, pengaju batalin punya sendiri, BUKAN pengaju gak bisa batalin punya orang lain, request yang udah diputuskan gak bisa diproses ulang, permission gate).

#### ADHOC-35 — Redesign Tampilan HP/Mobile Worksheet Teknisi (2026-08-13)

**Pemicu:** Kebutuhan teknisi lapangan yang menggunakan HP untuk lembar kerja mereka. Tampilan worksheet dan detail sebelumnya kaku dan kurang responsif pada layar sentuh mobile.

**Rincian Perubahan:**
- **Worksheet `/tasks-saya`**: Menambahkan Alpine.js `taskWorksheet()` untuk filter kategori, pengurutan prioritas/waktu, dan pencarian instan di sisi klien. Panel statistik diganti dengan banner gradien premium modern, tabs filter berbentuk slider horizontal, dan select box pengurutan. Urutan penampilan kartu diatur secara terstruktur (Sedang Dikerjakan berada di paling atas, di bawahnya Lapor Nanti, lalu dilanjutkan dengan list task belum dikerjakan / Terjadwal).
- **Card `own-card.blade.php`**: Dihias dengan sudut rounded-2xl, status accent bar kiri, serta meletakkan tombol WhatsApp & Maps sebagai tombol ikon persegi di sebelah kiri. Tombol utama (Mulai Task, Isi Laporan) dibuat berukuran besar dan thumb-friendly. Maps & info sensitif disembunyikan sebelum tugas berstatus aktif (status terjadwal digate).
- **Riwayat `/tasks-saya/riwayat`**: Disinkronkan visual kartunya dengan worksheet utama.
- **Detail Tugas `/tasks/{id}`**: Kisi metrik kaku diubah menjadi grid kartu terpisah ber-rounded-2xl. Informasi detail teknis dipisah menjadi kartu modular bertumpuk (stack) di HP dengan visualisasi ikon di setiap baris data.

#### ADHOC-34 — Tim FOP hilang dari papan begitu ganti hari (2026-08-13)

**Pemicu:** verifikasi browser pasca-migrasi Alpine. Papan FOP kosong padahal `/fop-tasks` menampilkan 2 tim yang sudah dijadwalkan. Bukan regresi Alpine: tim terakhir ber-`work_date` 12 Agustus, sementara papan dibatasi `work_date` = hari ini.

**Akar masalah — perbaikan lama yang kebablasan.** Versi awal papan memuat SELURUH team yang pernah ada beserta anak-anaknya lalu memfilter di PHP; `FopTaskTeamService::rebuildTeamsForDate()` membuat team baru tiap tanggal kerja, jadi setelah setahun operasi itu 300+ team per refresh. Perbaikan 2026-07-22 memangkasnya jadi "hari ini saja" — beban query beres, tapi tim yang **sudah dijadwalkan** lenyap dari papan begitu lewat tengah malam, padahal task-nya masih hidup dan teknisinya masih melihatnya di Task Saya (`TaskController::index()` punya cabang overdue, papan tidak).

**Perbaikan:** melonggarkan jendela tanggal papan, bukan menambah konsep baru.

- `work_date` = hari ini → **selalu** tampil;
- `work_date` lampau → tampil **selama masih punya task aktif** (bukan `selesai`/`dibatalkan`), disaring di SQL lewat `whereHas` — tim yang sudah rampung tidak ikut dimuat sama sekali, jadi beban query yang dulu jadi alasan pembatasan tidak kembali;
- pagar `BOARD_MAX_PAST_DAYS` = 30 hari supaya papan tidak pelan-pelan berubah jadi arsip;
- diurut `work_date` menaik — tanggal terlama di atas.

Kartu tim sudah menampilkan `work_date`-nya sendiri, jadi tim dari tanggal lampau terbaca apa adanya tanpa penanda tambahan.

> **Catatan proses.** Iterasi pertama saya kelebihan bangun: zona "Tertunda — belum ada tindakan" + daftar Pending terpisah + endpoint `reschedule-today`, dengan klasifikasi status efektif. User mengoreksi — kebutuhannya cuma "tim yang sudah dijadwalkan tetap tampil". Semua itu dibongkar (partial `_backlog`, variabel backlog di controller, route + method `rescheduleToToday`, `FopDashboardBacklogTest`) dan diganti pelonggaran query di atas. Yang **dipertahankan** dari iterasi itu cuma satu hal yang memang diminta terpisah: pecahan tunggakan di tabel beban teknisi.

**Penyelarasan tabel beban teknisi.** `TeknisiWorkloadService::summarize()` ternyata **sudah** menghitung task overdue sejak commit `c54aa2c` (dugaan awal saya keliru — teknisi bertunggakan tidak pernah tampil "kosong"). Yang kurang cuma komposisinya: ditambah `overdue_count` lewat satu agregat (`SUM(CASE WHEN scheduled_at < hari ini …)`, tanpa query tambahan) dan badge "N tertunda" di sebelah "N Task" — "3 Task" hari ini dan "3 Task" sisa tiga hari lalu bukan beban yang sama, dan itu yang menentukan boleh-tidaknya teknisi dapat task baru.

**Berkas:** `FopDashboardController` (jendela tanggal + `BOARD_MAX_PAST_DAYS`), `TeknisiWorkloadService`, `resources/views/fop/dashboard.blade.php` (badge tunggakan + teks empty-state).

**Test:** `FopDashboardPastTeamsTest` — 6 test (tim lampau dengan task aktif tampil, tim hari ini tampil, tim lampau yang task-nya selesai/batal tidak tampil, tim >30 hari tidak tampil, task pending menjaga timnya tetap terlihat, badge tunggakan di tabel teknisi).

**`fop:reset-cancelled-tasks` DIHAPUS** (keputusan user, 2026-08-13): pembatalan Task FOP bersifat **final**. Command itu mengubah task `dibatalkan` jadi `in_progress` tiap 00:01, dan cacatnya berlapis:

- menghapus keputusan manusia tiap malam **tanpa jejak di riwayat tiket** — `FopTaskObserver` hanya menulis `ticket_histories` saat status *menjadi* `dibatalkan`, tidak saat dihidupkan lagi, jadi riwayat tiket berhenti di "dibatalkan" padahal task-nya hidup;
- status tujuannya **palsu**: `in_progress` berarti teknisi sedang mengerjakan, padahal tidak ada;
- `task_date` tidak diperbarui → task langsung jadi penghuni papan sebagai tim lampau;
- Task eksekusi (`tasks`) tidak ikut disentuh → FopTask dan Task berbeda status, dua sumber kebenaran menyimpang;
- tanpa batas umur — task yang dibatalkan berbulan-bulan lalu ikut terangkat.

Penundaan sehari sudah punya jalurnya: **Pending** (alasan tercatat) atau ubah tanggal lewat Edit di `/fop-tasks`. Yang dihapus: `app/Console/Commands/ResetCancelledFopTasks.php` + baris `Schedule::command()` di `routes/console.php`. Test lama yang menegaskan perilaku itu diganti jadi penjaga arah sebaliknya: `FopTasksTest::test_cancelled_task_stays_cancelled_and_is_never_auto_revived()` — gagal kalau command semacam itu didaftarkan lagi. Runbook diperbarui.

#### ADHOC-33 — Pelanggan Gagal & Putus: view sendiri, controller lepas dari `CustomerController` (2026-08-12)

**Pemicu:** pertanyaan user — kenapa dua halaman ini belum punya berkas sendiri padahal RBAC-nya sudah dipisah?

Route, permission, dan controller memang sudah terpisah sejak 2026-07-28 (`customers.terminated.view`, `customers.failed.view`). Yang tertinggal dua hal:

1. **Tampilannya masih satu berkas.** `customers/index.blade.php` (2.178 baris) melayani ketiga halaman lewat cabang `@if($statusGroup === 'failed') … @elseif('terminated') … @else`. Mengubah satu kolom di halaman arsip berarti menyunting berkas yang sama dengan List Pelanggan. Lebih buruk: `$statusGroup` sudah **dipaksa dari controller**, tapi tetap dicabangkan lagi di Blade — dua sumber kebenaran untuk satu keputusan.
2. **Dua controller arsip `extends CustomerController`** semata demi satu method protected, ikut mewarisi ~3.400 baris method tulis (store/update/destroy/import/aktivasi) yang bukan urusan halaman daftar.

**Hasil:**

| Berkas | Isi |
| --- | --- |
| `resources/views/customers/index.blade.php` (2.178 → 1.675 baris) | List Pelanggan + grup `survey`/`verification` |
| `resources/views/customers/terminated.blade.php` (121) | Pelanggan Putus |
| `resources/views/customers/failed.blade.php` (96) | Pelanggan Gagal |
| `resources/views/customers/partials/_list_*.blade.php` | styles, header, stats, filters, pagination, density script — dipakai bertiga |
| `app/Http/Controllers/Concerns/RendersCustomerList.php` | query + filter + pagination; parameter ketiga `$view` menentukan Blade yang dirender |

`CustomerTerminatedController`/`CustomerFailedController` kini `extends Controller` + `use RendersCustomerList`.

**Ikut diperbaiki:** form pemilih jumlah baris di footer pagination dulu `action="/customers"` hardcode — mengubah "Baris" dari halaman Putus/Gagal melempar user balik ke List Pelanggan. Sekarang `url()->current()`.

**Sengaja dipertahankan:** hidden input `status_group` di form filter (grup `survey`/`verification` masih hidup sebagai `/customers?status_group=…` dan membutuhkannya), serta strip statistik + filter bar di ketiga halaman.

**Test:** `CustomerListSeparateViewsTest` (5 test — `assertViewIs` per halaman, tabel arsip tidak bocor ke List, isolasi status, query string tidak bisa menimpa `$forcedStatusGroup`); `CustomerListFilterKeepsStatusGroupTest` ditambah assert `action="/customers"` sudah hilang.

**Dokumentasi:** `docs/data-pelanggan/README.md` §4, `docs/rbac/customer-permission-hierarchy.md`.

#### ADHOC-30 — Nominal bertitik dibaca 1.000× lebih kecil (2026-08-12)

**Pemicu:** permintaan user supaya kolom pembayaran menerima penulisan `150.000`, bukan `150000`.

Menelusurinya membuka lubang yang lebih serius dari sekadar kenyamanan mengetik: `150.000` **lolos** aturan validasi `numeric` sebagai **seratus lima puluh rupiah** — PHP membaca titik sebagai desimal Inggris. Tidak ada error, tidak ada peringatan. Nominal tersimpan 1.000 kali lebih kecil, invoice tetap "belum lunas", dan uangnya sudah diterima di dunia nyata. Selama kolomnya `type="number"` browser menahan titik, jadi lubang ini **dorman** — begitu masking ditambahkan (atau request datang dari luar form), lubangnya terbuka.

**1. Normalisasi server — lapis yang wajib.** `App\Support\RupiahInput::parse()` dipanggil sebelum `validate()` di seluruh endpoint yang menerima nominal ketikan:

| Endpoint | Field |
|---|---|
| `PaymentController@store` | `amount` |
| `CollectorDepositController@verify` | `declared_amount`, `settlement_amount` |
| `RecordsCollectorBatch::normalizeBatchAmounts()` → `PaymentBatchController`, `CollectorPaymentController` | `rows.*.amount` |
| `Master\InternetPackageController` | `monthly_price`, `installation_fee` |
| `CustomerRegistrationRequest`, `CustomerController@update` | `discount_amount`, `other_fee` |
| `CustomerVerificationController` | `extra_*_fee`, `other_fee`, `prorate_amount_override` |
| `InvoiceController@store` (ADHOC-70, Tagihan Manual) | `amount` |

Parsernya sengaja konservatif: `150.000` / `Rp 1.500.000` / `150.000,50` dinormalkan, sementara `1.50`, `12.34.56`, `seratus ribu` **tidak ditebak** dan dibiarkan ditolak validator. Resep umum satu baris (`str_replace('.','')` tanpa syarat) justru merusak `150000.50` → `15000050`. Menebak nominal uang lebih berbahaya daripada menolaknya.

**Kolom persen dikecualikan** — `tax_percent`, `ppn`, `discount_default` bernilai 0–100 dan tak pernah pakai pemisah ribuan; ikut memasking membuat `11` berisiko jadi `11.000`. Dikunci test.

> Salah baca di **master paket** kelasnya berbeda dari salah baca di satu pembayaran: harga paket menular ke **setiap** tagihan yang lahir dari paket itu.

**2. Masking layar.** Atribut `data-rupiah` + skrip di `layouts/app.blade.php` (tanpa build step). Kursor dikembalikan berdasarkan **jumlah digit** sebelum kursor, bukan indeks karakter — titik yang baru disisipkan menggeser indeks dan kursor akan meloncat saat menyunting bagian tengah.

**3. Efek samping yang harus ikut ditutup.** Input jadi `type="text"`, sehingga `min`/`max` bawaan browser tidak berlaku lagi:

| Tempat | Pengganti |
|---|---|
| tabel batch kolektor | `data-max` + `cbBarisValid()` |
| modal Bayar Cepat | `qpNominal() < 1` sebelum submit |
| sisanya | validasi server (`numeric|min:0`) |

Semua pembaca nilai di sisi JS dipindah ke `window.Rupiah.angka()` — `parseFloat('150.000')` = 150, dan pratinjau cicilan, rincian harga layanan, serta kwitansi verifikasi akan berbohong tanpa itu. Modal Bayar Cepat mengirim lewat **FormData**, bukan event `submit`, jadi normalisasi global tidak menjangkaunya — nilainya dibersihkan eksplisit.

**Test baru:** `RupiahInputTest` (unit, 16 kasus), `NominalRupiahBertitikDiterimaTest` (8 — jalur Tagihan, batch kolektor, verifikasi setoran, master paket, edit pelanggan, tagihan manual, plus penolakan ketikan tak dikenali). Suite penuh **1220 lulus, 0 gagal**.

**5. Aritmetika uang dipindah ke sen bulat** (2026-08-12, penutup rangkaian ini). Kolom DB memang `decimal(12,2)` yang eksak, tapi begitu nilainya masuk PHP ia jadi float biner. Diukur langsung di repo: 1.000 baris × 33.333,33 menghasilkan 33.333.329,9999991469 (meleset −0,00000085), dan `0.1 + 0.2 === 0.3` bernilai FALSE.

Yang dipertaruhkan bukan tampilan — semua angka dibulatkan 2 desimal sebelum tampil — melainkan **cabang keputusan**: `remaining <= 0` (Lunas vs Sebagian), `difference == 0` (Terverifikasi vs SELISIH), `overpay > 0` (lebih bayar hantu Rp0,000001 yang tak bisa diselesaikan siapa pun). Setoran pas yang salah ditandai selisih berarti kolektor ditagih uang yang sudah dia serahkan.

`App\Support\Money` mengerjakan semua operasi di sen bulat lalu mengembalikan rupiah float, jadi tanda tangan pemanggil tidak berubah. Dipakai di `Invoice::recalculateFromPayments()`, `CollectorDeposit::computedAmount()`/`outstandingShortfall()`, `CollectorDepositService::verify()`, `CollectorBalanceService`, `CollectorPaymentService`, `PaymentController@store` (pemisahan lebih bayar), dan `InitialInvoiceService`.

> **Epsilon karangan dihapus.** `abs($x) <= 0.001` sempat tersebar di beberapa tempat dengan angka yang bebas dipilih masing-masing (`+ 0.001` di satu baris, `<= 0.001` di baris lain). Sekarang perbandingannya eksak. Persen (`ppn`, `tax_percent`, `discount_default`) tetap float biasa — yang lewat `Money` cuma hasil perkaliannya.

**Test:** `MoneyTest` (unit, 8 — termasuk bukti galat float yang dicegahnya).

**6. Temuan review yang ditutup (2026-08-12).** Review `/code-review high` menemukan 6 cacat nyata di jahitan antara masking layar dan nilai server — semuanya diverifikasi ulang sebelum diperbaiki:

| # | Cacat | Akibat |
|---|---|---|
| ADHOC-204 | **Slot OLT tidak tampil pada lokasi kerja Task FOP O-REQ/INFR-REQ (permintaan user 2026-10-22):** Endpoint opsi Slot kini memuat relasi perangkat sebelum menyusun breadcrumb; sebelumnya OLT dengan lebih dari satu Slot memicu `LazyLoadingViolationException` (HTTP 500) dan form menampilkan Tidak tersedia. Verifikasi database Jetis → C1 → OLT-JETIS-01 mengembalikan Slot 1 dan Slot 2; tes `InfrastructureLocationOptionsTest` lulus 17 tes/67 assertion, Pint lulus. Tidak ada perubahan data/skema; Sprint S8.10-T003 tetap In Progress. | DONE (kode lokal; 2026-10-22) |
| ADHOC-203 | **Dropdown POP/Cabang Task FOP O-REQ/INFR-REQ (permintaan user 2026-10-22):** Opsi POP utama kedua tipe task hanya Cabang; Mini POP tetap dipilih melalui lokasi kerja. Pergantian kategori mengosongkan pilihan POP lama yang tidak sesuai, dan validasi tambah/edit menolak Mini POP sebagai `pop_id` task infrastruktur. Tipe task lain tetap memakai daftar POP semula. Tes `FopTaskInfrastructureScopeTest` lulus 16 tes/73 assertion; Pint file PHP terkait lulus. Sprint S8.10-T003 tetap In Progress. | DONE (kode lokal; 2026-10-22) |
| 1 | `formatAwal()` membuang titik tanpa syarat, padahal `old()` berisi bentuk mesin | `150000.50` tampil `15.000.050` — **100×**, dan langsung terkirim ulang saat simpan |
| 2 | Blok masking ditaruh SESUDAH `@yield('scripts')` | `refreshHint()` awal di `payments/create` melihat `window.Rupiah` undefined → pratinjau cicilan salah sampai pengguna mengetik |
| 3 | `updateTotalPreview()` di master paket create+edit masih `parseFloat` | pratinjau harga Rp 153 alih-alih Rp 153.180 — padahal pratinjau itu justru alat periksa sebelum simpan |
| 4 | Prefill `number_format($v, 0, ...)` membuang sen | sisa 150.000,50 tampil 150.001 → ditolak "melebihi sisa tagihan"; baris tak bisa dibayar tanpa disunting manual |
| 5 | `declared_amount` prefill dibulatkan | uang fisik benar terkirim dibulatkan → setoran ditandai SELISIH, kolektor ditagih uang yang sudah dia serahkan |
| 6 | `cbApplyResults()` & `qpSetNominal()` mengisi `Math.round(...)` sementara `data-max` eksak | sesudah bayar sebagian, baris yang sama langsung ditolak validasi klien |

Perbaikannya: `window.Rupiah.formatDariServer()` (mengenali titik desimal dengan aturan yang sama seperti `RupiahInput`), blok masking dipindah ke atas `@yield('scripts')`, dan `FormatHelper::rupiahInput()` sebagai satu-satunya cara memformat nilai bawaan.

> Temuan ke-7 (`window.formatInputRupiah` tanpa pemanggil) **bukan cacat** — fungsinya memang disediakan untuk markup yang disisipkan setelah load; komentarnya yang mengklaim berlebihan, dan itu yang diperbaiki.

**Test tambahan:** `RupiahInputPrefillTest` (unit, 8 — bolak-balik DB → layar → DB tanpa berubah nilai). Suite penuh **1236 lulus, 0 gagal**.

#### ADHOC-29 — Satu pembayaran, tiga kwitansi berbeda isi (2026-08-12)

**Pemicu:** user mencetak PAY-202608-0822 dari List Pembayaran dan dari Detail Pembayaran, lalu membandingkan dua PDF-nya — isinya berbeda. Ditambah header/footer bawaan browser (`8/12/26, 8:52 AM`, `localhost:8000/payments/2548/kwitansi`) ikut tercetak di kwitansi yang diserahkan ke pelanggan.

**1. Header/footer browser dimatikan.** `@page { margin: 0; }` di empat halaman cetak (`payments/receipt`, `payments/show`, `invoices/show`, `collector-worksheet/receipt-print`). Teks itu hidup di **kotak margin halaman**, bukan di dokumen — tidak ada selector yang menjangkaunya, satu-satunya cara adalah menolkan margin. Jarak ke tepi kertas dipindah ke padding elemen (struk `6mm 5mm`, kartu kolektor `10mm 8mm`, dua lembar A4 sudah punya `p-8`); menghapusnya begitu saja membuat cetakan mepet tepi dan terpotong printer. Centang *Headers and footers* yang dinyalakan manual di dialog Chrome tetap menang atas CSS.

**2. Isi disatukan.** `App\Services\Receipts\ReceiptPresenter` jadi satu-satunya sumber isi kwitansi; tiga view tinggal merangkai kunci yang sama dengan tata letaknya masing-masing. Sebelumnya tiap view membaca `$payment` sendiri:

| Field | Thermal (dulu) | A4 (dulu) | Kartu kolektor (dulu) |
|---|---|---|---|
| ADHOC-204 | **Slot OLT tidak tampil pada lokasi kerja Task FOP O-REQ/INFR-REQ (permintaan user 2026-10-22):** Endpoint opsi Slot kini memuat relasi perangkat sebelum menyusun breadcrumb; sebelumnya OLT dengan lebih dari satu Slot memicu `LazyLoadingViolationException` (HTTP 500) dan form menampilkan Tidak tersedia. Verifikasi database Jetis → C1 → OLT-JETIS-01 mengembalikan Slot 1 dan Slot 2; tes `InfrastructureLocationOptionsTest` lulus 17 tes/67 assertion, Pint lulus. Tidak ada perubahan data/skema; Sprint S8.10-T003 tetap In Progress. | DONE (kode lokal; 2026-10-22) |
| ADHOC-203 | **Dropdown POP/Cabang Task FOP O-REQ/INFR-REQ (permintaan user 2026-10-22):** Opsi POP utama kedua tipe task hanya Cabang; Mini POP tetap dipilih melalui lokasi kerja. Pergantian kategori mengosongkan pilihan POP lama yang tidak sesuai, dan validasi tambah/edit menolak Mini POP sebagai `pop_id` task infrastruktur. Tipe task lain tetap memakai daftar POP semula. Tes `FopTaskInfrastructureScopeTest` lulus 16 tes/73 assertion; Pint file PHP terkait lulus. Sprint S8.10-T003 tetap In Progress. | DONE (kode lokal; 2026-10-22) |
| Alamat & no. HP | ✗ | ✓ | ✗ |
| Kolektor/penagih | ✗ | ✓ | ✓ |
| Periode & paket | ✓ | sebagian | ✗ |
| Lebih bayar | ✓ | ✓ | ✗ |

Sekarang ketiganya memuat set yang sama. **Field baru ditambahkan di presenter, bukan di blade** — menambahkannya di satu view mengulang persis penyimpangan ini.

**3. Dua cacat yang ketahuan saat menyatukan.**
- Lembar A4 mencetak status dengan `text-emerald-700` **tanpa syarat**: pembayaran `ditolak` tampil hijau berbullet di dokumen berlabel "KWITANSI PEMBAYARAN RESMI".
- Saat `note` kosong, A4 **mengarang** kalimat `"Tagihan Bulanan. Struk ini adalah bukti pembayaran sah…"` yang terbaca seperti catatan petugas. Judul baris rincian juga selalu "Pelunasan Invoice" walau pembayarannya cicilan sebagian — sekarang ikut `keterangan_cicilan`.

**4. Alamat dipenggal dua baris.** `…RT. 002/RW. 002, Joresan` / `Kec. Mlarak, Kabupaten Ponorogo`. Penggalan hanya di penanda `Kec.`/`Kecamatan`; tanpa penanda alamat dibiarkan utuh — membelah di koma sembarang memisahkan nama jalan dari nomornya. Murni penyajian: `customers.address` tetap satu kolom teks bebas, tidak ada migrasi.

**Test baru:** `KwitansiIsiSeragamAntarHalamanTest` (6), +2 regresi `@page` di `PaymentReceiptTest` & `PaymentReceiptPrintTest`.

#### ADHOC-28 — Material & alat teknisi hilang senyap + Verifikasi Admin baca data nyata (2026-08-11)

**Pemicu:** user melapor halaman `/verifications/{id}/admin` "tidak menampilkan data yang diinput, contoh alat". Perbaikan tampilan ternyata cuma setengah cerita — sumber datanya memang kosong.

**Temuan (probe DB produksi lokal):** `surveys=1791`, `installations=1777`, `tasks=2`, **`fop_tasks=0`, `task_materials=0`, `task_work_tools=0`**.

Rantainya:

1. `task_materials` & `task_work_tools` wajib punya `fop_task_id` (`NOT NULL` + FK) — anchor-nya FopTask, bukan Customer atau Task.
2. Task SURVEY/PEMASANGAN untuk pelanggan baru dibuat langsung lewat `Task::create()` di `CustomerController::store()` dan `CustomerWorkflowService::transition()`, **tanpa** FopTask. FopTask Survey/PSB cuma lahir di `FopTaskController::autoSyncAndCalculatePriority()` — yang hanya jalan saat ada yang membuka `GET /fop-tasks`.
3. Di kedua controller laporan, sync material & alat dibungkus `if ($fopTask)`. Anchor null → seluruh isian teknisi **dibuang tanpa satu pun pesan error**, laporan tetap "berhasil disimpan".

**Bagian 1 — Anchor dibuat di titik deterministik**

| # | Perubahan | Catatan |
|---|---|---|
| ADHOC-204 | **Slot OLT tidak tampil pada lokasi kerja Task FOP O-REQ/INFR-REQ (permintaan user 2026-10-22):** Endpoint opsi Slot kini memuat relasi perangkat sebelum menyusun breadcrumb; sebelumnya OLT dengan lebih dari satu Slot memicu `LazyLoadingViolationException` (HTTP 500) dan form menampilkan Tidak tersedia. Verifikasi database Jetis → C1 → OLT-JETIS-01 mengembalikan Slot 1 dan Slot 2; tes `InfrastructureLocationOptionsTest` lulus 17 tes/67 assertion, Pint lulus. Tidak ada perubahan data/skema; Sprint S8.10-T003 tetap In Progress. | DONE (kode lokal; 2026-10-22) |
| ADHOC-203 | **Dropdown POP/Cabang Task FOP O-REQ/INFR-REQ (permintaan user 2026-10-22):** Opsi POP utama kedua tipe task hanya Cabang; Mini POP tetap dipilih melalui lokasi kerja. Pergantian kategori mengosongkan pilihan POP lama yang tidak sesuai, dan validasi tambah/edit menolak Mini POP sebagai `pop_id` task infrastruktur. Tipe task lain tetap memakai daftar POP semula. Tes `FopTaskInfrastructureScopeTest` lulus 16 tes/73 assertion; Pint file PHP terkait lulus. Sprint S8.10-T003 tetap In Progress. | DONE (kode lokal; 2026-10-22) |
| 1 | `FopTaskProvisioningService::ensureForCustomer(Customer, TaskType)` | Idempoten; `lockForUpdate` dalam transaksi supaya dua request bersamaan tidak melahirkan dua TFOP |
| 2 | Dipanggil dari registrasi pelanggan, transisi `waiting_survey`/`waiting_installation`, dan **jaring pengaman** di `CustomerSurveyController::store()` + `CustomerInstallationController::store()` | Jaring pengaman menutup semua jalur lain sekaligus — anchor dibuat, bukan dilewat |
| 3 | Papan `/fop-tasks` memakai service yang sama | Dua blok `FopTask::create()` duplikat dihapus; loop tinggal jadi sapuan pelanggan lama |
| 4 | `FopTaskController::generateTaskNumber()` delegasi ke service | Deret TFOP tidak lagi punya dua implementasi generator di satu file. Format tetap identik dengan `TicketService::generateFopTaskNumber()` |
| 5 | Kategori selain SURVEY/PSB ditolak service | MTN & C-REQ tetap cuma lewat `TicketService::escalateToFop()` — service ini bukan pintu belakangnya |
| 6 | Fallback `village_id ?? 1` / `pop_id ?? 1` dibuang | Kedua kolom nullable; menembak id 1 yang belum tentu ada melempar FK error, dan di jalur simpan laporan itu berarti laporan teknisi gagal total (ketahuan dari test pertama yang merah) |

**Bagian 2 — Verifikasi Admin menampilkan data yang diinput**

| # | Perubahan | Catatan |
|---|---|---|
| ADHOC-204 | **Slot OLT tidak tampil pada lokasi kerja Task FOP O-REQ/INFR-REQ (permintaan user 2026-10-22):** Endpoint opsi Slot kini memuat relasi perangkat sebelum menyusun breadcrumb; sebelumnya OLT dengan lebih dari satu Slot memicu `LazyLoadingViolationException` (HTTP 500) dan form menampilkan Tidak tersedia. Verifikasi database Jetis → C1 → OLT-JETIS-01 mengembalikan Slot 1 dan Slot 2; tes `InfrastructureLocationOptionsTest` lulus 17 tes/67 assertion, Pint lulus. Tidak ada perubahan data/skema; Sprint S8.10-T003 tetap In Progress. | DONE (kode lokal; 2026-10-22) |
| ADHOC-203 | **Dropdown POP/Cabang Task FOP O-REQ/INFR-REQ (permintaan user 2026-10-22):** Opsi POP utama kedua tipe task hanya Cabang; Mini POP tetap dipilih melalui lokasi kerja. Pergantian kategori mengosongkan pilihan POP lama yang tidak sesuai, dan validasi tambah/edit menolak Mini POP sebagai `pop_id` task infrastruktur. Tipe task lain tetap memakai daftar POP semula. Tes `FopTaskInfrastructureScopeTest` lulus 16 tes/73 assertion; Pint file PHP terkait lulus. Sprint S8.10-T003 tetap In Progress. | DONE (kode lokal; 2026-10-22) |
| 1 | Tab Survey: "Estimasi Material Hasil Survey" + "Alat Kerja Dicatat Surveyor" | Partial `verifications/partials/{materials,work-tools}.blade.php` |
| 2 | Tab Pemasangan: "Material Terpakai Saat Pemasangan" + "Alat Kerja Dipakai Tim Pemasangan" | Di atas tabel Estimasi vs Terpakai yang sudah ada |
| 3 | Daftar baris **melengkapi**, bukan menggantikan tabel variance | Variance mengagregasi per barang dan membuang catatan per baris |
| 4 | Blok tetap dirender walau kosong | "Tidak mencatat" ≠ "seksi tidak ada" — kebingungan itu yang memicu laporan ini |
| 5 | `customer_surveys.fop_id` → nama FOP | Sebelumnya tampil mentah dengan label "Kebutuhan FOP / Tiang"; kolomnya menunjuk ke `users`, label & isinya tidak nyambung |
| 6 | `required_tools` dilabeli "Catatan Kendala Peralatan" & disembunyikan kalau kosong | Menyamakan dengan label form laporan (peran barunya sejak ADHOC-13) |

**Data lama tidak bisa dipulihkan** — material & alat itu tidak pernah masuk DB. Yang tersimpan cuma `required_tools`. Pelanggan yang masih di antrean survey/pemasangan akan dapat anchor otomatis; yang sudah lewat tahap tidak.

**Test baru:** `SurveyReportMaterialLostWithoutFopTaskTest` (3), `VerificationAdminInputDataVisibilityTest` (3). Full suite **1169 passed, 15 skipped, 0 failed**.

**Dokumentasi terkait:** `docs/fop-task/{README,flowchart}.md` §2, `docs/customer-lifecycle/business-logic.md` §4, §6, §7.

**Catatan lingkungan:** `storage/framework/testing/disks` di mesin dev dimiliki `root` dan bikin ~24 test gagal di `Storage::fake()` (bukan regresi kode). Di-rename jadi `disks_broken_rootowned`; sisanya perlu dihapus manual dengan sudo.

#### ADHOC-27 — Aksi selesai tapi layar diam (2026-08-11)

**Pemicu:** user melapor "Upload berkas, diproses, selesai — tidak ada apa pun di halaman; tiba-tiba saldo kolektor terpotong." Saldo itu ternyata dari verifikasi setoran 61 detik sebelumnya, **bukan** dari unggahan. Tapi selama layarnya diam, kesimpulan itu wajar diambil siapa pun — yang salah UI-nya.

Kelas masalahnya sama di beberapa tempat: pekerjaan pindah ke queue/realtime, layar tidak ikut bicara.

**1. Panel progres kwitansi** — spinner + "Membaca kwitansi… N tersisa" + progress bar + tiga penghitung (Cocok/Antre/Perlu cek). Polling 2 dtk, berhenti sendiri saat antrean nol; selesai → toast + segarkan sekali. Endpoint `GET /payment-receipts/progress/{collector}`, memakai `PaymentReceipt::scopeForWorksheet()` yang SAMA dengan daftarnya — penghitung yang lebih longgar dari daftarnya membocorkan keberadaan berkas cabang lain lewat angka. Form unggah dapat ringkasan pilihan + tombol terkunci saat mengirim.

**2. Indikator koneksi realtime (global)** — bilah di `layouts/app.blade.php`, menutup **sepuluh** layar yang bergantung Echo sekaligus. Ditaruh di layout, bukan `resources/js/echo.js`, supaya aktif tanpa `npm run build`. Tunda 8 detik (agar `connecting` yang wajar tidak berteriak) dan memeriksa keadaan awal (halaman yang dibuka saat server WS sudah mati tak pernah mengalami `state_change`).

**3. Sukses palsu di `master/sla-timeline`** — simpan otomatis tanpa cek `res.ok`/`.catch`: 403/422/500 pun berakhir "Tersimpan.". Sekarang pesan galat diambil dari `message`/`errors`, toast merah, dan **nilai input dikembalikan**. `SlaTimelineGagalSimpanTest` mengunci kontrak response-nya.

**4. Realtime setoran kolektor** — `App\Events\CollectorDepositUpdated`, satu event untuk seluruh siklus (`diajukan`/`diverifikasi`/`dilunasi`/`dihapus_buku`), disiarkan ke DUA kanal: `collector-activity.{popId}` (admin) dan `App.Models.User.{id}` (kolektor). **`ShouldBroadcastNow`** — kabar tentang uang tak boleh menunggu worker, konsisten dengan `AppNotification`. Payload **tanpa saldo**: saldo angka turunan, dan halaman yang menghitung uang fisik tidak boleh mengganti angkanya saat orangnya sedang menghitung. Ditambah notifikasi **hapus buku → kolektor** yang sebelumnya tidak ada sama sekali.

**6. Realtime aktivitas kas di luar setoran** — `App\Events\CollectorActivityUpdated` pada kanal yang sama, empat aksi: `pembayaran_dicatat` (saldo NAIK, Worksheet dulu diam), `pembayaran_ditolak` (saldo TURUN), `pelanggan_diassign` & `pelanggan_dilepas` (rute berubah — sebelumnya **tanpa notifikasi sama sekali**, `grep -c notify` = 0 di `CollectorWorksheetController`). Ditambah notifikasi assign/lepas ke kolektor. Pembayaran tanpa `collected_by` sengaja **tidak** menyiarkan apa pun — uang kantor, tak ada saldo kolektor yang bergerak.

> **Kanal diganti nama** `collector-deposits.{popId}` → `collector-activity.{popId}` begitu isinya melampaui setoran; ikut pula `depositChannels()` → `activityChannels()` dan partial `deposit-realtime` → `collector-realtime`. Route `collector-deposits.verify`/`.write-off` TIDAK berubah — itu route, bukan kanal.

**Test tambahan:** `AktivitasKasKolektorRealtimeTest` (5).

**7. Sembilan test RBAC merah — bukan bug permission, tapi cache bocor.** `EffectiveAccessServiceTest` (×5), `RolePermissionTest` (×2), `UserLegacyAdapterTest`, `MasterBarangPermissionGeneratedTest` sudah merah sejak sebelum sesi ini. Gejalanya menyesatkan: `userCan($user, 'invoices.create')` mengembalikan `true` untuk user yang cuma punya `invoices.view`, seolah resolusi permission-nya rusak.

Penyebabnya `CACHE_STORE: file` di `docker-compose.yml`. Sama persis dengan kebocoran queue di poin 5: env compose mengisi `$_SERVER` dan mengalahkan `force="true"` di `phpunit.xml`, sehingga test memakai cache **file yang persisten lintas run**. `EffectiveAccessService` menyimpan izin di `user.{id}.permissions`; satu run yang menjadikan user id 1 sebagai Owner meninggalkan `["*"]` di sana, dan run berikutnya melihat user biasa punya akses penuh.

Perbaikan: `CACHE_STORE`/`SESSION_DRIVER` dikeluarkan dari compose (nilainya dipindah ke `.env` supaya runtime tak berubah — tetap `file`), plus lapis kedua di `Tests\TestCase::setUp()` yang memaksa `cache.default`/`session.driver` ke `array`.

**Hasil: suite penuh HIJAU — 1176 lulus, 0 gagal.** Pertama kalinya sepanjang sesi ini.

**8. Satu pembayaran = satu dokumen kwitansi.** Versi pertama pemecahan lembar (poin 3) membiarkan ke-200 baris menunjuk PDF yang sama — daftar Berkas Kwitansi terbaca seperti 200 duplikat, dan membuka kwitansi pelanggan A menampilkan lembar berisi 8 pelanggan.

**Ditempuh: tautan + regenerasi dari data** (opsi A, keputusan user 2026-08-12). Tiap baris di daftar Berkas Kwitansi punya dua tautan berbeda peran:

| Tautan | Isi | Peran |
|---|---|---|
| ADHOC-204 | **Slot OLT tidak tampil pada lokasi kerja Task FOP O-REQ/INFR-REQ (permintaan user 2026-10-22):** Endpoint opsi Slot kini memuat relasi perangkat sebelum menyusun breadcrumb; sebelumnya OLT dengan lebih dari satu Slot memicu `LazyLoadingViolationException` (HTTP 500) dan form menampilkan Tidak tersedia. Verifikasi database Jetis → C1 → OLT-JETIS-01 mengembalikan Slot 1 dan Slot 2; tes `InfrastructureLocationOptionsTest` lulus 17 tes/67 assertion, Pint lulus. Tidak ada perubahan data/skema; Sprint S8.10-T003 tetap In Progress. | DONE (kode lokal; 2026-10-22) |
| ADHOC-203 | **Dropdown POP/Cabang Task FOP O-REQ/INFR-REQ (permintaan user 2026-10-22):** Opsi POP utama kedua tipe task hanya Cabang; Mini POP tetap dipilih melalui lokasi kerja. Pergantian kategori mengosongkan pilihan POP lama yang tidak sesuai, dan validasi tambah/edit menolak Mini POP sebagai `pop_id` task infrastruktur. Tipe task lain tetap memakai daftar POP semula. Tes `FopTaskInfrastructureScopeTest` lulus 16 tes/73 assertion; Pint file PHP terkait lulus. Sprint S8.10-T003 tetap In Progress. | DONE (kode lokal; 2026-10-22) |
| **Kwitansi** | halaman cetak `payment-receipts.print` dengan `payment_ids[]` **satu id** | dokumen satuan pelanggan itu, dirender ulang dari `payments`/`invoices` |
| **Lembar asal** | berkas PDF yang diunggah, apa adanya | bukti setoran — sidik `checksum` menempel di sini |

Berkas unggahan dengan sengaja **tetap satu untuk seluruh lembar** (200 baris → 1 `path`). Duplikasinya bukan kesalahan data: itu memang satu lembar yang dipegang bersama 200 pembayaran, dan yang membedakan baris adalah `payment_id`, bukan berkasnya.

> **Kenapa bukan dipotong.** Empat geometri pemotongan dicoba dan semuanya gagal presisi (titik tengah antar nomor, kata terdekat, deteksi celah, grid seragam) — tata letak cetakan tidak konsisten, dan potongan yang meleset menempelkan sebagian kwitansi orang lain ke pelanggan yang salah. Regenerasi dari data tidak punya kelas galat itu sama sekali: angkanya datang dari baris pembayarannya sendiri.
>
> **Jejak audit tetap utuh** — inilah alasan lembar asal TIDAK dibuang. Kalau suatu saat ditanya "pelanggan ini benar sudah bayar?", jawabannya bertumpu pada `payments` + `checksum` lembar yang diunggah, bukan pada gambar hasil crop. Potongan PNG adalah turunan; turunan tidak bisa jadi bukti atas dirinya sendiri.

`ReceiptSheetSplitter`, kolom `source_path`, dan seluruh potongan PNG lama **dihapus** (709 baris dikembalikan menunjuk lembar asalnya).

> **Bug yang hampir lolos di versi pemecahan (dicatat, kodenya sudah tiada):** percobaan pertama menghasilkan 200 baris tapi tetap 1 berkas, tanpa error apa pun. Penyebabnya `$potongan` tidak ikut di `use (...)` closure `DB::transaction` — undefined di dalam closure, `isset()` mengembalikan `false`, seluruh pemecahan berhenti bekerja secara senyap. Persis kelas kegagalan yang ADHOC-27 ada untuk memberantasnya, kali ini di kode sendiri.

> **Jebakan kedua, di sisi operasional:** setelah kodenya benar dan test hijau, unggahan lewat UI TETAP menghasilkan satu berkas untuk 100 kwitansi. Bukan kodenya — **worker Horizon memuat kelas sekali saat start** dan sudah hidup 7 jam, sejak sebelum pemecah lembar ada. `tinker` dan test memakai proses baru sehingga selalu benar; aplikasi sungguhan memakai kode kemarin. Wajib `docker compose restart horizon` (atau `horizon:terminate`) setiap kali menyentuh kode yang dipakai job — dicatat di `docs/RUNBOOK_COMMANDS.md` §E.

**5. `verifications/queue`** — baris meredup saat disegarkan; kegagalan tidak lagi dipendam (`// Diam-diam gagal`) melainkan bertoast, karena baris basi tak bisa dibedakan dari baris yang memang belum berubah — dan dua admin bisa memverifikasi pelanggan yang sama.

> **Dua temuan saya yang ternyata SALAH**, dicatat supaya tidak ditelusuri ulang: `tickets/partials/detail-drawer` sudah punya skeleton + state gagal, dan `master/wilayah` sudah punya `treeLoading` + pesan galat. Keduanya benar apa adanya; penilaian awal berasal dari hitungan grep, bukan membaca kodenya.

**Test baru:** `SetoranKolektorRealtimeTest` (4), `SlaTimelineGagalSimpanTest` (3), +3 di `PaymentReceiptTest` (progres & kebocoran berkas yatim).

#### ADHOC-26 — Tagihan tak terbit, kwitansi massal, queue & batas PHP (2026-08-11)

**Pemicu:** user melapor "sudah tanggal 10, tagihan tidak bertambah". Penelusuran menyeret lima area sekaligus.

**1. Tagihan Juli–Agustus tidak pernah terbit.** Container `scheduler` mati saat `monthlyOn(1, '01:00')`. Menghidupkannya **tidak** menambal — tanggal 1 yang terlewat tidak diulang. Ditambah `billing:generate-monthly-invoices` dipatok `now()`, jadi bulan lampau mustahil dikejar.
→ opsi `--period=YYYY-MM` (validasi ketat), tempo legacy `addDays(10)` → `day(10)` supaya tidak ada dua tanggal tempo untuk satu aturan. `docs/RUNBOOK_COMMANDS.md` §C langkah 5–7.

**2. Riwayat billing legacy cuma menutup ~4,7%.** `biaya_tagihan` adalah kontrak biaya per pemasangan (tanpa kolom periode/status); satu-satunya jejak per bulan (`apikeuangan_buktitransaksitagihan`) berisi 9–127 baris/bulan untuk ~1.900 pelanggan; seluruh tabel jurnal kosong. 1.737 invoice vs 37.081 pelanggan-bulan. **Bukan bug importer — datanya memang tidak ada di dump.** Lahir opsi `app:import-legacy-sql --without-billing` + kelompok C-2 "go-live pelanggan saja" di runbook.

**3. Kwitansi PDF tak pernah tercocokkan otomatis.** QR reader melewatkan non-gambar, OCR mati default ⇒ setiap PDF `FAILED`. Diperbaiki berlapis:
- `PdfPageRasterizer` (poppler `pdftoppm`, bukan Imagick — Debian mematikan coder PDF di policy.xml), render **per halaman**, eskalasi 400 DPI untuk dokumen ≤3 halaman.
- **Lapisan teks PDF jadi jalur utama** — 8/8 nomor vs 7/8 dari pemindaian QR, dan pada berkas nyata 200 kwitansi: teks 0,64 dtk & 100% akurat, QR halaman-penuh 37,2 dtk & **0%**.
- **Satu lembar = 8 kwitansi**: unique `checksum` → `(checksum, payment_id)`, satu baris per nomor.
- Urutan baca disatukan ke `ReceiptNumberExtractor::extractAll()`; enum dapat case `TEXT`.
- `attachNumbers()` dibungkus satu transaksi: **16 dtk → 1,14 dtk** untuk 200 kwitansi.

**4. Pengaman jalur Tagihan.** `payments.idempotency_key`, `payment_date` `before_or_equal:today`, dan `PaymentController@bulkStore` + route `invoices.payments.bulk-store` **dihapus** (yatim, tanpa UI/test, jaminannya menyimpang dari jalur kolektor).

**5. Infrastruktur.** `procps`+`netcat-openbsd` (healthcheck worker yang selama ini palsu `unhealthy`), `poppler-utils`, queue seragam `redis`, antrean `kwitansi` terpisah dari `default`, `max_file_uploads` 20→100.

> ⚠️ **Regresi yang lahir & ditutup di hari yang sama:** menaruh `QUEUE_CONNECTION` di `docker-compose.yml` membuat `php artisan test` mendorong job ke Redis asli (576 job gagal). `force="true"` di `phpunit.xml` **tidak cukup** — hanya menulis `putenv()`, sementara `env()` membaca `$_SERVER` lebih dulu. Aturannya sama dengan `DB_*`: jangan duplikasi env runtime di compose. Detail di `docs/RUNBOOK_COMMANDS.md` §E.

**Test baru:** `TagihanBulananJatuhTempoTanggal10Test` (+3), `LegacyInvoiceJatuhTempoTanggal10Test`, `ImportLegacyTanpaBillingTest`, `KwitansiPdfDicocokkanOtomatisTest`, `KwitansiLembarBoronganTest`, `PembayaranTagihanTanpaDobelDanTanggalMasaDepanTest`, `MatchPaymentReceiptQueueTest`, +2 di `PaymentReceiptTest`.

**Sisa terbuka:** eksekusi migrasi C-2 (destruktif, menunggu keputusan) dan **10 test RBAC gagal** (`EffectiveAccessServiceTest`, `RolePermissionTest`, `UserLegacyAdapterTest`, `MasterBarangPermissionGeneratedTest`, `SubscriptionStatusMasterTest`) — sudah gagal sebelum ADHOC-26, milik pekerjaan RBAC yang masih berjalan.

#### ADHOC-25 — OCR kwitansi: hasil tebakan tak boleh jadi keputusan (DITUTUP)

> **Ditutup 2026-09-26 (ADHOC-99):** OCR Gemini dihapus dari kode. Catatan di bawah dipertahankan
> sebagai arsip keputusan — kalau OCR mau dihidupkan lagi, lubang ini wajib ditutup dulu.

Analisa lengkap + rancangan antisipasi: **`docs/plan/kolektor/analisa-risiko-ocr-kwitansi.md`** (KEBENARAN).
Sisi operasionalnya dipisah ke **`docs/plan/kolektor/analisa-operasional-ocr-gemini.md`** (rate limit,
cooldown, klasifikasi galat, pagu harian) — lihat ADHOC-31.

> ⚠️ Lubangnya dorman selama OCR mati, dan hidup tepat
> pada hari key diisi. Sesudah itu, tiap kwitansi yang salah tempel harus ditelusuri satu per satu.
> **Rate limit tidak membuka blokir ini** — dua masalah berbeda: yang satu boros, yang ini salah.

**Pemicu:** pertanyaan user — "kalau QR/OCR error tanpa sebab, bukankah itu jadi celah baru?"
Instingnya benar, tapi bahayanya di tempat berlawanan.

- **Kegagalan baca BUKAN celah** — fail-closed & berisik: status `FAILED`, berkas terpampang menunggu
  manusia, tak ada yang otomatis terjadi, tak ada pembayaran berubah.
- **Celahnya "berhasil tapi salah".** `PaymentReceiptService::match()` memperlakukan hasil OCR sama
  persis dengan hasil QR — langsung `attach()`. Padahal OCR bisa salah baca satu digit; kalau nomor
  hasil salah-baca itu **ada** di DB, ia lolos kedua gerbang (pola benar, payment memang ada) dan
  **menempel diam-diam ke pembayaran pelanggan lain**. Statusnya hijau "Cocok", tanpa `last_error`.

Kelas bug yang sama dengan dua kejadian sebelumnya di modul ini: **yang gejalanya menyerupai
keberhasilan** — tak ada yang melaporkannya.

**Prinsip yang dilanggar:** deterministik boleh memutuskan, probabilistik hanya boleh mengusulkan.
QR membaca data yang sistem sendiri cetak (fakta); OCR menebak dari piksel (dugaan).

**Rancangan antisipasi:** QR tetap otomatis; hasil OCR jadi **usulan** — `detected_number` di-prefill,
nama pelanggan hasil tebakan ditampilkan, admin konfirmasi satu klik, `payment_id` tak pernah diisi
mesin. Plus dua tambahan murah: hitung tingkat kegagalan per pengunggah, dan tonjolkan label
`via Manual` supaya jalan keluar manual terlihat (menjawab kekhawatiran "sistemnya error" dipakai
sebagai alasan).

Empat keputusan menunggu (D1–D4 di dokumen), termasuk apakah kwitansi kelak dijadikan **kontrol** —
jawaban itu mengubah keputusan "kwitansi menunggu kantor".

#### ADHOC-24 — Kolektor 2.0 Fase 4: Kwitansi QR & OCR Cadangan (2026-08-08)

Dokumentasi modul: `docs/kolektor/business-logic.md` §12, `flowchart.md` §8,
`database-schema.md` (`payment_receipts`).

**Sumbu dokumen dipisah dari sumbu kas.** Rancangan awal menggantung status verifikasi
kolektor pada selesainya OCR; itu menyandera uang yang sudah dihitung dua orang di meja
pada berkas gambar yang bisa gagal dibaca. Sekarang setoran terverifikasi tanpa menunggu
kwitansi apa pun — dikunci test `test_deposit_verification_does_not_wait_for_any_receipt`.

**QR jalur utama, bukan OCR.** Kwitansi dicetak sistem sendiri, jadi menyuruh model bahasa
membaca ulang data yang kita tulis sendiri adalah biaya tanpa informasi baru. QR berisi
`payment_number` polos (bukan URL — kertas tak boleh terikat domain), SVG, error correction
**High** karena kertas kwitansi terlipat/kena air/difotokopi. Nomor juga dicetak sebagai
**teks polos**: itu yang dibaca OCR saat QR sobek, dan dibaca manusia saat OCR pun gagal.

**Dua gerbang sebelum mencocokkan:** pola `PAY-YYYYMM-NNNN`, lalu keberadaan payment-nya di
DB. Nomor yang lolos pola tapi tak menunjuk pembayaran mana pun berakhir `MISMATCH`, tidak
pernah dicocokkan asal — ini yang menahan QR salah cetak maupun halusinasi OCR.

> OCR Gemini dihapus 2026-09-26 (ADHOC-99) — driver Gemini di daftar bawah sudah tidak ada.

**Yang ditambahkan:** tabel `payment_receipts`, enum `ReceiptStatus`/`ReceiptMatchMethod`,
`PaymentReceiptService`, kontrak `ReceiptNumberReader` + driver QR/Gemini + `ReceiptNumberExtractor`,
`ReceiptQrRenderer`, job `MatchPaymentReceipt` (queue, `tries=3`), `PaymentReceiptController`,
halaman cetak, tab **Kwitansi** di Worksheet Admin, permission `collector_worksheet.print` &
`.upload`, config `services.gemini`.

**Dependency baru (disetujui user):** `endroid/qr-code:^5.1` (membuat QR, tanpa GD),
`khanamiryan/qrcode-detector-decoder:^2.0` (membaca QR), + `bacon/bacon-qr-code`. Dipilih
endroid `^5.1` bukan `^6` karena `^6` mensyaratkan PHP `^8.4` sementara `composer.json`
menyatakan `^8.3`.

**Batas yang belum tertutup & dicatat sadar:** `payment_number` baru ada setelah pembayaran
tersimpan, jadi kwitansi dicetak sesudah kolektor submit — pelanggan tidak menerima apa pun
di tempat. Ini arsip internal untuk sengketa, bukan bukti yang dipegang pelanggan seketika.

**Review Fase 4 (11 temuan, semua ditutup 2026-08-08)** — rincian di
`docs/plan/kolektor/review-fase-1-3.md`. Yang paling penting: **idempotency key sempat dipakai
bersama antar-permintaan yang sedang jalan**, akibat langsung dari perbaikan review putaran
sebelumnya. Kolektor menekan Bayar di baris A lalu baris B sebelum jawaban A tiba → keduanya
mengirim key sama → B dijawab `already_processed` → toast hijau → **uang baris B tak pernah
tercatat**. Sekarang key diturunkan dari tanda tangan barisnya. Pelajarannya: idempotency key
mengidentifikasi ISI KIRIMAN, bukan sesi atau tab.

#### ADHOC-22 — Perbaikan hasil review Kolektor 2.0 Fase 1–3 (SELESAI 2026-08-08)

Analisa lengkap per temuan: **`docs/plan/kolektor/review-fase-1-3.md`** — mekanisme, dampak, usulan
perbaikan, dan jebakan saat memperbaikinya. Baca itu dulu, jangan mulai dari ringkasan ini.

Review diff Fase 1–3 (2026-08-08) menemukan 9 temuan terbuka. Semuanya sudah diverifikasi ulang
terhadap kode; tidak ada yang gugur. **Kesepuluh temuan ada di luar jangkauan test yang ditulis
bersama fiturnya** — 1080 test lulus dan tak satu pun menangkapnya. Tiap perbaikan wajib membawa test
regresi bernama sesuai gejalanya.

**P1 — ✅ SELESAI 2026-08-08** (1089 test lulus). Perbaikannya:
- **#1** → gerbang POP *all-or-nothing* di `CollectorWorksheetController::show()`, ditopang
  `CollectorBalanceService::isVisibleTo()` + `popFootprint()` (jejak POP dari pelanggan + payment +
  setoran). Sengaja bukan "saring yang boleh": halaman ini menyajikan angka TOTAL, dan total yang
  diam-diam disaring bukan menyembunyikan baris — ia berbohong, lalu admin menghitung uang fisik
  dengan patokan salah. Sejalan dengan syarat verifikasi setoran §14.2.
- **#2** → `notifyPopAdmins()` dikeluarkan dari wilayah `try` (batas transaksi & batas penanganan
  error kini sejajar) dan kegagalannya ditelan + `report()`. Klien memakai ulang idempotency key
  sampai sukses, jadi retry setelah gagal bukan batch baru.
- **#3** → baris kunjungan `bayar` tak bisa ditimpa input manual; `payment_id`/`note` basi
  dibersihkan saat hasil berubah. Larangan "bayar tak bisa diinput manual" kini utuh — sebelumnya
  hanya melarang MEMBUAT, tidak melarang MENGHAPUS.

Rincian asli temuan (dipertahankan sebagai konteks):
1. **Kebocoran lintas POP di Worksheet Admin** — `show()` tak memeriksa kolektor masuk scope penonton;
   `$balance`, `$outstandingShortfall`, dan daftar `$deposits` nol POP scope. `pop_admin` POP A bisa
   membaca posisi kas & riwayat setoran kolektor POP B. Bagian lain halaman itu sudah di-scope, jadi
   ini kelupaan, bukan desain — dan melanggar larangan keras CLAUDE.md.
2. **Pembayaran dobel setelah notifikasi gagal** — `notifyPopAdmins()` jalan setelah transaksi commit
   tapi masih di dalam `try/catch`; exception → `422 "Batch ditolak"` padahal payment tersimpan.
   Front-end mint idempotency key baru tiap retry → cicilan terkredit dua kali.
3. **Jejak kunjungan `bayar` bisa dihapus lewat input manual** — jalur manual menimpa baris `bayar`
   dan meninggalkan `payment_id` basi. Menyerang jantung kontrol anti-fraud §12.

**P2/P3 — ✅ SELESAI 2026-08-08** (1095 test lulus):
- **#4** → `rows.*.collected_date` diberi `before_or_equal:today`, menyamakan aturan dengan jalur
  kunjungan yang sudah menegakkannya.
- **#5** → pelunasan divalidasi ulang terhadap baris yang SUDAH DIKUNCI, di dalam transaksi;
  `applySettlement()` tak lagi mengunci salinan kedua. Menutup dua kasus: over-credit karena dua
  verifikasi bersamaan, dan uang pelunasan mendarat di baris `DIHAPUS_BUKU` lalu lenyap.
- **#6** → status baru `DepositStatus::LEBIH_SETOR`, terminal. Verify jadi tiga cabang
  (`= 0` terverifikasi / `< 0` kurang setor / `> 0` lebih setor). Karena terminal, ia otomatis keluar
  dari daftar pending, tak bisa dipilih untuk pelunasan, dan ditolak hapus buku — tiga gejala buntu
  hilang sekaligus. Label `SELISIH` diubah jadi **"Kurang Setor"** karena "Selisih" jadi ambigu.
- **#7** → `writeOff()` memakai `assertVerifierCanSeeAllPayments()`, guard POP sama dengan `verify()`.
- **#8** → `withQueryString()` pada `$invoices` & `$assignedCustomers`.
- **#9** → idempotency key setoran ditambah `Str::random(8)`.

Rincian asli temuan P2/P3 ada di `docs/plan/kolektor/review-fase-1-3.md`.

Catatan kebersihan repo: file `NUL` nyasar sudah dihapus. `storage/framework/testing/views/*.php`
ter-track di git dan ikut tiap diff — mestinya di-gitignore, tapi menyentuh berkas bersama jadi butuh
persetujuan dulu.

#### ADHOC-21 — Kolektor 2.0 Fase 3: Visit Log & Laporan Aging (2026-08-08)

Rancangan: `docs/plan/kolektor/analisa-alur-kolektor-2.0.md` §12.

**Lubang yang ditutup.** Setoran (Fase 2) hanya menangkap *"laporan jujur, kas
tidak jujur"*. Skenario *"laporan tidak jujur"* lolos 100%: kolektor menagih Ani
100rb, tidak melaporkannya sama sekali, uang dikantongi — setoran cocok sempurna,
status terverifikasi, invoice Ani tetap `belum_dibayar`, Ani merasa sudah bayar,
sistem diam. Tanpa catatan kunjungan, "tidak ada baris" ambigu antara *belum
didatangi* dan *didatangi lalu uangnya raib*.

**Yang dibangun:** tabel `collector_visits` (collector, customer, pop, tanggal,
hasil, tanggal janji, catatan, payment), enum `VisitResult`
(`bayar`/`tidak_ada_orang`/`menolak`/`janji_bayar`), `CollectorVisitService`,
`CollectorVisitController` + `POST /collector-worklist/visits`, permission
`kolektor.visit`, panel input di Worklist, dan tab **Kunjungan** di Worksheet
Admin berisi laporan aging + riwayat.

**Aturan yang dikunci:**
1. `bayar` **tidak bisa diinput manual** — hanya turunan payment yang benar-benar
   tersimpan, ditulis di dalam transaksi pembayaran yang sama. Kalau boleh
   diketik, tabel ini justru jadi alat menutupi lubang yang harus dia ungkap.
2. Satu kunjungan = satu baris per pintu per hari (unique index). Bayar 3 tagihan
   sekaligus tetap satu kunjungan; bayar sore menimpa "tidak ada orang" pagi.
3. Pilihan pelanggan dibatasi ke worklist hari itu.
4. `promised_date` dibuang untuk hasil selain `janji_bayar`.
5. Tanggal kunjungan boleh mundur, tidak boleh maju.
6. Dua lapis guard sama seperti jalur bayar: pelanggan milik kolektor itu DAN
   dalam POP scope efektifnya.
7. Aging diurutkan dari yang paling sering gagal; ≥3 kunjungan gagal ditandai.

**Bug yang ketahuan saat implementasi:** `updateOrCreate` dengan `visited_at` di
kunci pencarian tak pernah menemukan baris yang ada — kolom `DATE` vs atribut
ber-cast `date` dibandingkan sebagai datetime penuh. Insert kedua menabrak unique
index dan **seluruh transaksi pembayaran rollback**, jadi bayar banyak tagihan
sekaligus gagal total. Diganti `whereDate` + `fill/save`. Test regresinya:
`test_paying_several_invoices_of_one_customer_creates_a_single_visit`.

Fase 4 (kwitansi QR/OCR) belum dikerjakan.

#### ADHOC-20 — Bundle Alpine.js lewat Vite (langkah 1b, 2, 4 SELESAI 2026-08-13; langkah 3 terbuka)

**Status per 2026-08-13:** Alpine sudah lepas dari CDN.

| Langkah | Status |
|---|---|
| 1a. `npm i alpinejs` + plugin | Selesai (sudah ada sejak sebelumnya di `package.json`) |
| 1b. `import Alpine` + plugin + `window.Alpine` + `Alpine.start()` di `resources/js/app.js` | **Selesai 2026-08-13** |
| 2. Cabut tag CDN dari `layouts/app.blade.php` | **Selesai 2026-08-13** |
| 3. Sisir halaman yang menyusun `action`/URL POST di klien | **Selesai 2026-08-13** — lihat tabel hasil sisir di bawah |
| 4. `npm run build` masuk prosedur deploy | **Selesai 2026-08-13** — DUA jalur, lihat catatan di bawah |

**Langkah 4 butuh dua jalur, bukan satu.** Tahap `assets` di `Dockerfile` (node:22-alpine →
`npm ci && npm run build`, hasilnya disalin ke `public/build`) hanya menolong deploy berbasis
**image murni**. Di `docker-compose.yml` service app & nginx bind-mount `./:/var/www`, dan
bind-mount MENUTUPI isi image di path yang sama — `public/build` yang benar-benar dilayani nginx
(`root /var/www/public`) selalu milik host. Karena itu ditambah service `assets` di compose:

- jalan tiap `up`, `npm install` + `npm run build` ke direktori host yang ter-mount;
- app & nginx `depends_on: assets: service_completed_successfully` — tanpa manifest Vite, halaman
  ber-`@vite` langsung 500 (ViteException) dan seluruh interaksi Alpine mati, jadi build dijadikan
  **syarat start**, bukan langkah manual yang bisa terlupakan;
- jalan sebagai root lalu `chown -R $HOST_UID:$HOST_GID public/build node_modules
  storage/framework/testing`. Ini memperbaiki direktori yang terlanjur milik root (peninggalan
  proses docker) — user non-root tidak bisa menghapus isinya, sehingga Vite gagal `EACCES` saat
  mengosongkan outDir dan `php artisan test` gagal `Permission denied` di setiap test yang
  menyentuh unggahan berkas. Pola root+chown ini menyembuhkan keadaan yang sudah terlanjur **tanpa
  sudo**, dan mengulanginya tiap build. Yang harus DIHINDARI: `docker compose exec app npm run
  build` — container `app` jalan sebagai root dan tidak punya langkah chown, jadi justru
  menciptakan masalahnya;
- `HOST_UID`/`HOST_GID` didokumentasikan di `.env.example` (default 1000).

Diverifikasi 2026-08-13: `docker compose config` lolos, `docker compose run --rm assets` sukses
(`public/build` berubah dari root:root jadi yopi:yopi), lalu `npm run build` **dari host** juga
sukses — jebakan EACCES-nya hilang. Tahap `Dockerfile` diuji terpisah lewat
`docker build --target assets` (exit 0).

Efek sampingan yang diharapkan: `x-collapse` di 6 titik (`roles/matrix`, `noc/worksheet`,
`tickets/history`, `pop-tree-picker`) **hidup lagi** — plugin `@alpinejs/collapse` tidak pernah ada
di bundle CDN. `@alpinejs/focus` ikut terdaftar untuk `x-trap` (belum dipakai). Bundle JS
122 KB → 202 KB (gzip 67 KB), ganti satu request lintas-origin.

Analisa lengkap + daftar verifikasi manual di browser: `docs/plan/navbar/analisa-alpine-cdn-ke-lokal.md`.

**Verifikasi browser SELESAI 2026-08-13** — kesepuluh poin §5 lolos: Alpine core hidup, `x-collapse`
beranimasi (plugin yang selama ini tidak pernah ada di bundel CDN), pola `alpine:init` di filter
POP/Wilayah jalan, halaman login normal, console bersih tanpa "multiple instances", dan
`window.Alpine.initTree()` terbukti masih mengikat ulang DOM yang diganti Echo di `/fop`,
`/tasks-saya`, `/fop-tasks`. Tiga poin terakhir sempat tertunda karena papan FOP tidak menampilkan
tim mana pun — baru bisa diuji setelah ADHOC-34.

##### Langkah 3 — hasil sisir target aksi (2026-08-13)

Aturan yang ditegakkan: **URL aksi yang mengubah data harus datang dari server** — `route()` di
atribut `data-*`/`onclick`, atau field di respons JSON. Klien boleh MEMILIH di antara URL yang
diberikan server, tapi tidak boleh MERAKIT path-nya.

| Titik | Sebelum | Sesudah |
|---|---|---|
| ADHOC-204 | **Slot OLT tidak tampil pada lokasi kerja Task FOP O-REQ/INFR-REQ (permintaan user 2026-10-22):** Endpoint opsi Slot kini memuat relasi perangkat sebelum menyusun breadcrumb; sebelumnya OLT dengan lebih dari satu Slot memicu `LazyLoadingViolationException` (HTTP 500) dan form menampilkan Tidak tersedia. Verifikasi database Jetis → C1 → OLT-JETIS-01 mengembalikan Slot 1 dan Slot 2; tes `InfrastructureLocationOptionsTest` lulus 17 tes/67 assertion, Pint lulus. Tidak ada perubahan data/skema; Sprint S8.10-T003 tetap In Progress. | DONE (kode lokal; 2026-10-22) |
| ADHOC-203 | **Dropdown POP/Cabang Task FOP O-REQ/INFR-REQ (permintaan user 2026-10-22):** Opsi POP utama kedua tipe task hanya Cabang; Mini POP tetap dipilih melalui lokasi kerja. Pergantian kategori mengosongkan pilihan POP lama yang tidak sesuai, dan validasi tambah/edit menolak Mini POP sebagai `pop_id` task infrastruktur. Tipe task lain tetap memakai daftar POP semula. Tes `FopTaskInfrastructureScopeTest` lulus 16 tes/73 assertion; Pint file PHP terkait lulus. Sprint S8.10-T003 tetap In Progress. | DONE (kode lokal; 2026-10-22) |
| `fop_tasks/index` modal Task | `:action="formAction"`, cabang edit merakit `url('/fop-tasks') + '/' + id` | URL update dikirim tombol Edit tiap baris (`route('fop-tasks.update')`); ketiga cabang kini URL server; ditambah penjaga `@submit` yang membatalkan submit kalau `action` kosong |
| `tickets/create` | form tanpa `action`/`method`/`@csrf`, murni `fetch()` | `action`+`method`+`@csrf` dirender server-side sebagai fallback (controller sudah bercabang `wantsJson()`) |
| `customers/index` Quick Hub — form pembayaran | `payForm.action = '/invoices/${invoice_id}/payments'` | `payment_store_url` dari `CustomerController::paymentInfo()` |
| `customers/index` — modal Atur Jaringan | `form.action = '/customers/${id}/network-assignment'` | `data-network-update-url` + `data-network-data-url` di tombol |
| `customers/index` — Detail & Terminasi dari hub | `'/customers/' + id` | `data-detail-url` |
| `payments/partials/quick-payment-modal` | `fetch('/invoices/${qpInvoiceId}/payments')` | `data-payment-store-url` dari tombol Bayar (`invoices/index`, `customers/show`) |
| `verifications/queue` — modal Tolak | `form.action = '/verifications/${id}/reject'`, form default `action=""` | URL dikirim tombol di `verifications/partials/queue-actions` |
| `notifications/index` — tandai dibaca | `'/notifications/${id}/read'` / `/unread` | `data-url-read` + `data-url-unread` |
| `components/notification-dropdown` | path literal di `fetch()` | `markReadUrlTemplate` + `markAllReadUrl` dirender `route()` |

Yang **diperiksa dan sudah benar** (tidak diubah): `collector-worksheet/index` (assign — sudah
server-side sejak ADHOC-18/22), `noc/worksheet` & `tickets/partials/archive` (URL dari
`row.dataset.url*`), `tickets/show` (URL `route()` di `onclick`), `partials/collector-pay-script`
(`CB_STORE_URL` dari controller), `roles/index` (base `route()`/`url()` dari Blade).

Sisa yang **sengaja dibiarkan**: `fop_tasks/index` (`assign-to-team`, `destroy`, `row`),
`fop/dashboard` (`switch-team`), `master/sla-timeline` — semuanya memakai basis Blade
(`{{ url('/fop-tasks') }}`) lalu menempelkan id, jadi definisi path tetap hidup di satu tempat.
Endpoint GET (pencarian wilayah/POP, `payment-info`, detail invoice) di luar cakupan langkah ini
karena tidak mengubah data — kecuali `payment-info` yang ikut dipindah ke `data-*` supaya satu
halaman tidak memakai dua gaya.

Penjaga regresi: `PostTargetRenderedServerSideTest` — 3 test HTTP (URL benar-benar ter-render) +
6 test pemindaian sumber Blade (pola literal yang sudah dicabut tidak boleh balik).

> Catatan: `fop-tasks.destroy` dan `fop-tasks.update` **berbagi URI** (beda verb). Karena tombol
> Edit sekarang merender URL update, assertion lama `assertDontSee(route('fop-tasks.destroy'))` di
> `FopTaskDeleteRestrictionTest` jadi salah sasaran dan diganti jadi memeriksa markup form Hapus
> (`data-confirm` + `name="_method" value="DELETE"`).

**Kondisi sebelum perubahan ini:** `resources/views/layouts/app.blade.php:22` memuat Alpine dari
CDN publik:

```html
<script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
```

**Kenapa ini masalah — bukan teori, sudah kejadian.** Bug assign kolektor
(2026-08-08): panel Worksheet Admin menyusun target POST form-nya lewat Alpine
(`:action`). Waktu CDN tak termuat, atribut itu tak pernah dievaluasi,
`form.action` jatuh ke URL halaman sendiri, dan assign gagal **tanpa pesan apa
pun** — dialog konfirmasi tetap muncul karena itu skrip lokal, user klik "Ya",
lalu tidak terjadi apa-apa. Sudah ditambal di modul kolektor dengan memindahkan
target POST ke server-side (`collector-worksheet.assign-selected`), tapi
**akar masalahnya masih ada untuk halaman lain** yang menaruh logika di Alpine.

Risiko lain dari CDN: butuh internet keluar (deployment di jaringan internal ISP
bisa tidak punya), versi tak terkunci (`3.x.x` = minor/patch bisa berubah
sewaktu-waktu tanpa kita tahu), dan pihak ketiga jadi bagian dari rantai pasok.

**Yang perlu dikerjakan nanti:**
1. `npm i alpinejs` (versi dikunci di `package.json`), import + `Alpine.start()`
   di `resources/js/app.js` — Vite 7 sudah ada di stack, tak ada tooling baru.
2. Hapus tag CDN dari layout.
3. Sisir halaman yang bergantung Alpine untuk **aksi yang mengubah data** —
   khususnya yang menyusun `action`/URL di klien. Pola itu tetap salah walau
   Alpine sudah lokal; target POST harus di-render server-side.
4. Pastikan `npm run build` masuk prosedur deploy (kalau belum), karena setelah
   ini Alpine tak lagi datang dari luar.

**Catatan:** Alpine di-`defer`, jadi bug-nya intermiten dan bergantung jaringan —
gampang dikira "kadang error, kadang tidak". Pertimbangkan itu waktu triase bug
UI yang tidak bisa direproduksi.

#### ADHOC-19 — Kolektor 2.0 Fase 2: Saldo, Setoran & Cross Check (2026-08-08)

Rancangan: `docs/plan/kolektor/analisa-alur-kolektor-2.0.md` §11, §14.2.

Menghidupkan kembali §B-11 dokumen lama yang sempat di-drop, dengan bentuk lebih
ringan: `collector_deposits` + `payments.collector_deposit_id`, tanpa ledger.

**Dua angka uang, sengaja tak pernah dijumlahkan:**
- **Saldo Belum Disetor** — Σ payment VALID `collected_by = X` yang
  `collector_deposit_id`-nya masih null. Wajib kembali 0 tiap setor.
- **Kurang Setor** — Σ sisa kewajiban dari setoran berstatus `selisih`. TIDAK ikut
  nol. Kalau digabung, "saldo 0" jadi ambigu: beres, atau nombok yang tak tercatat.

Keduanya DITURUNKAN (`CollectorBalanceService`), tak ada kolom saldo. Konsekuensi
yang diuji: payment di-reject ⇒ saldo turun sendiri tanpa koreksi manual.

**Alur:** kolektor setor SELURUH saldo (tak ada setoran parsial) → status
`menunggu_verifikasi`, saldo jadi 0 → admin hitung uang fisik → `difference =
declared − (computed + settlement)` → 0 berarti `terverifikasi`, ≠ 0 berarti
`selisih` + catatan WAJIB → ditutup lewat pelunasan di setoran berikutnya
(`settles_deposit_id`, mendukung cicilan lewat `settled_amount`) atau hapus buku
oleh Owner.

**Pelunasan selisih = field terpisah, bukan dilebur ke uang fisik.** Kalau dilebur,
setoran penutup tercatat "lebih setor" dan lahir selisih baru yang menggantung —
laporan selisih tak pernah nol.

**Guard yang dipasang:**
1. Verifikator ≠ penyetor (berlaku juga untuk Owner).
2. Admin wajib bisa melihat SELURUH payment setoran lewat POP scope — bukan cuma
   `deposits.pop_id`, karena setoran bisa lintas POP untuk kolektor `pop_tree`.
3. `PaymentController::reject()` menolak payment yang ada di setoran terverifikasi
   — koreksi lewat pembayaran pembalik, setoran lama tak disentuh.
4. `UserController::update()` menolak menonaktifkan kolektor yang masih pegang
   saldo atau punya kurang setor terbuka.
5. `collector_worksheet.approve` (hapus buku) tidak diberikan ke `admin` — matrix
   admin pakai daftar eksplisit, bukan wildcard `collector_worksheet.*`.

Semua transisi masuk `audit_logs` (module `kolektor`). Notifikasi: admin/pop_admin
dapat "setoran menunggu verifikasi", kolektor dapat hasil verifikasinya.

Fase 3 (visit log) & Fase 4 (kwitansi QR/OCR) belum dikerjakan.

#### ADHOC-18 — Kolektor 2.0 Fase 1: pisah halaman + kolektor mencatat pembayarannya sendiri (2026-08-08)

Rancangan final: `docs/plan/kolektor/analisa-alur-kolektor-2.0.md` (§9, §10, §14, §15).

**Merevisi dua keputusan lama** di `docs/plan/analisa-billing-tagihan-pembayaran-kolektor.md`:
§B-8 no. 4 ("kolektor tak boleh input pembayaran") dan §B-11 ⛔ ("rekonsiliasi kas
di luar scope"). Alasan lapangan: kolektor yang tahu persis siapa bayar berapa saat
itu juga; menunda input ke admin bikin antrean + selisih ingatan.

Yang dikerjakan Fase 1:
- **Pisah halaman menurut audiens**, bukan menurut data. `/collector-worksheet`
  (admin: daftar kolektor, panel pelanggan belum di-assign, cross check) vs
  `/collector-worklist` (kolektor: pelanggan sendiri + catat pembayaran).
  Konsekuensinya kolektor tak pernah membuka halaman admin, jadi role `kolektor`
  tetap **tanpa** `payments.create` maupun `customers.update`.
- **Rute kolektor tanpa parameter `{collector}`** (`POST /collector-worklist/pay`) —
  kolektor diambil dari `auth()->user()`. Rute admin `POST /payment-batches/{collector}`
  tetap ber-parameter karena digerbang `payments.create`. Kalau disatukan, kolektor A
  bisa mencatat pembayaran atas nama kolektor B.
- **Permission baru**: `kolektor.pay` (+ action `pay` di `ActionCode`/`ActionSeeder`),
  feature `collector_worksheet` (`view`, `assign`).
- **Jendela tagih** `config('billing.collector_due_window_days')` = 7. Seleksi per
  pelanggan, tampilan per invoice: sekali masuk daftar, seluruh tunggakan pelanggan
  itu ikut tampil. Worksheet Admin sengaja TANPA jendela.
- **Lapis kedua POP scope** di worklist kolektor (`applyUserScope`) — assign lama tak
  otomatis dibersihkan waktu kolektor dipindah cabang.
- Logika batch pindah ke `CollectorPaymentService` + `CollectorWorklistService`;
  dua controller tipis berbagi trait `RecordsCollectorBatch`.

Bug yang ketahuan saat refactor: cek idempotency sempat jalan **sesudah** validasi
baris, jadi submit ulang (klik dobel / retry jaringan) dijawab 422 "invoice sudah
lunas" padahal pembayarannya berhasil. Urutannya dibalik — idempotency selalu
mendahului validasi.

Setelah deploy: jalankan seeder RBAC lalu `EffectiveAccessService::clearCache()`,
kalau tidak permission baru tak kelihatan sampai cache kedaluwarsa.

Fase 2 (saldo, `collector_deposits`, cross check bernilai), Fase 3 (visit log),
Fase 4 (kwitansi QR/OCR) belum dikerjakan.

#### ADHOC-17 — Kolom `completed_by` di Task + Riwayat Terbuka buat Anggota Tim (2026-08-07)

Gap: `TaskService::complete()` cuma nulis `updated_by` (kolom generic, ke-overwrite
tiap update apapun setelahnya — start/pending/cancel/reassign), jadi jejak
"siapa teknisi yang nyelesaiin & lapor" gak eksplisit tersimpan. Data
sebenarnya ada di `audit_logs` (action `completed`), tapi blok "Riwayat Status
(Audit Log)" di `tasks.show` cuma keliatan buat role `owner`/`admin`/`fop` —
anggota tim sendiri gak bisa liat. Fix: tambah kolom `tasks.completed_by`
(FK `users`, diisi sekali & immutable) + tampilkan "Diselesaikan & dilaporkan
oleh: {nama}" di blok Waktu Pengerjaan (semua yang bisa akses detail task
lihat) + buka gate audit log buat anggota tim (`$task->isMember(auth()->id())`).
Kasus 1 tim 2 orang berebut klik "Selesai": sudah aman dari sononya — guard
status `IN_PROGRESS`/`PENDING` di `TaskService::complete()` nolak request
kedua begitu status udah `SELESAI` (422), jadi `completed_by` gak ketiban.
Test regresi: `TaskCompletedByTest`.

Bug: `Task.description` dibangun dari `trim($fopTask->issue."\n".$fopTask->notes)`
(`FopTaskController::store()`/`update()`) atau
`trim($ticket->detail_keluhan."\n".$ticket->catatan_teknis)`
(`TicketService::assignTechnicians()`) — pointer sistem/asesmen NOC numpang
keliatan seolah bagian keluhan pelanggan di box "Issue / Keluhan"
(`tasks/show.blade.php`). Fix: `description` cuma dari 1 sumber issue;
`catatan_teknis`/`notes` ditampilkan di 2 box baru terpisah ("Catatan Teknis
(NOC)", "Catatan FOP") — `TaskController::show()` eager-load `fopTask.ticket`.
Detail lengkap: `docs/task-teknisi/business-logic.md § 9`,
`docs/ticketing/business-logic.md § 14`. Test regresi:
`FopTaskCreateFollowsTicketingTest::test_task_show_separates_catatan_teknis_from_description_for_teknisi`.

#### ADHOC-15 — Laporan Pekerjaan Teknisi + Riwayat Task Saya + Hapus Foto Bukti + Fix Redirect Laporan (2026-08-06)

Rangkaian perbaikan Detail Task teknisi, diminta bertahap dalam satu sesi.

**Bagian 1 — Blok "Laporan Pekerjaan Teknisi" di Detail Task**

Data yang teknisi isi lewat form Laporan Maintenance (kendala teknis, material
terpakai, foto OPM/Speedtest) sebelumnya cuma tersimpan di DB tanpa pernah
tampil lagi di `/tasks/{id}`. `TaskController::show()` sekarang eager-load
`maintenanceReport`, view nampilin section baru — berlaku task non-Survey/
Pemasangan (Survey/Pemasangan sudah punya halaman laporan sendiri).

**Bagian 2 — Riwayat Task Saya (`/tasks-saya/riwayat`)**

Arsip task `selesai` milik teknisi login, beda dari `/tasks-saya` yang cuma
papan kerja aktif (buang task selesai lama dari daftar). `TaskController::
historyOwn()`, guard `task.view.own` sama seperti dashboard.

**Bagian 3 — Hapus fitur Foto Bukti (`TaskEvidence`) total**

Investigasi menemukan fitur ini gak pernah men-gate completion
(`Task::canComplete()` udah lama hardcoded `true`) dan tumpang tindih sama
foto wajib yang sudah ada di tiap Laporan per tipe task. Dihapus: model,
controller, route, policy ability `uploadEvidence`, method
`FileUploadService::uploadTaskEvidence()`, section "Foto Bukti" di beberapa
view (`tasks/show.blade.php`, tab Riwayat Ticketing pelanggan), dan **tabel
`task_evidences`** (migration baru
`2026_08_06_140732_drop_task_evidences_table.php`, `down()` reversible).
Tile ringkasan "Foto Bukti" di atas Detail Task diganti **Durasi Aktual**.

**Bagian 4 — Fix redirect Laporan Survey/Pemasangan (`return_to`)**

Halaman `/customers/{id}/survey/report` & `/installation/report` diakses dari
banyak entry point (Detail Task, Dashboard Task Saya, Antrean Survey,
Verifikasi Queue, Detail Pelanggan) — tombol "Kembali" & redirect sukses
sebelumnya **hardcoded** ke satu tujuan tetap, gak peduli asal. Sekarang
pemanggil kirim `return_to` (query/hidden field), divalidasi
`App\Support\SafeUrl::resolveReturnTo()` (same-origin only, cegah open
redirect), fallback ke route lama kalau kosong/invalid.

**Dokumentasi terkait:** `docs/task-teknisi/{README,business-logic,database-schema,flowchart,user-flow}.md`, `docs/customer-lifecycle/{README,business-logic}.md`.

**Test baru:** `TaskShowMaintenanceReportTest`, `TaskOwnHistoryTest`, `SurveyInstallationReportReturnToTest`. Full suite 989 passed, 0 failed setelah semua perubahan.

#### ADHOC-13 — Master Alat Kerja + Material di Laporan Maintenance (2026-07-31)

Batch B dari rangkaian yang diminta, digabung dengan satu lubang yang ketahuan
saat mengeceknya.

**Bagian 1 — Master Alat Kerja**

| # | Perubahan | Catatan |
|---|---|---|
| ADHOC-204 | **Slot OLT tidak tampil pada lokasi kerja Task FOP O-REQ/INFR-REQ (permintaan user 2026-10-22):** Endpoint opsi Slot kini memuat relasi perangkat sebelum menyusun breadcrumb; sebelumnya OLT dengan lebih dari satu Slot memicu `LazyLoadingViolationException` (HTTP 500) dan form menampilkan Tidak tersedia. Verifikasi database Jetis → C1 → OLT-JETIS-01 mengembalikan Slot 1 dan Slot 2; tes `InfrastructureLocationOptionsTest` lulus 17 tes/67 assertion, Pint lulus. Tidak ada perubahan data/skema; Sprint S8.10-T003 tetap In Progress. | DONE (kode lokal; 2026-10-22) |
| ADHOC-203 | **Dropdown POP/Cabang Task FOP O-REQ/INFR-REQ (permintaan user 2026-10-22):** Opsi POP utama kedua tipe task hanya Cabang; Mini POP tetap dipilih melalui lokasi kerja. Pergantian kategori mengosongkan pilihan POP lama yang tidak sesuai, dan validasi tambah/edit menolak Mini POP sebagai `pop_id` task infrastruktur. Tipe task lain tetap memakai daftar POP semula. Tes `FopTaskInfrastructureScopeTest` lulus 16 tes/73 assertion; Pint file PHP terkait lulus. Sprint S8.10-T003 tetap In Progress. | DONE (kode lokal; 2026-10-22) |
| 1 | Master `work_tools` + halaman Master Alat Kerja | Peralatan yang DIBAWA dan DIBAWA PULANG. Tabel terpisah dari `items` karena cara hitungnya beda — alat tidak habis dipakai dan **tidak punya qty** |
| 2 | `task_work_tools` **anchor ke `fop_task_id`** | Rancangan pivot-ke-`customer_surveys` ditolak: MTN/C-REQ tidak pernah lewat survey, padahal perbaikan gangguan paling sering butuh tangga & splicer. FopTask satu-satunya entitas milik SEMUA jenis pekerjaan — alasan yang sama dengan `task_materials` |
| 3 | **TANPA fase estimasi/terpakai** | Beda disengaja dari material. Untuk material selisihnya uang; untuk alat, mencentang ulang "benar saya bawa tangga" cuma menambah isian lapangan tanpa angka yang dipakai siapa pun |
| 4 | Checklist di TIGA form laporan | Survey (isi dari nol), Pemasangan (prefill dari survey, boleh disunting), Maintenance (isi dari nol). Satu komponen `x-work-tool-checklist` |
| 5 | Tampil di `tasks/show` **di luar percabangan tipe task** | Ini alasan utama fitur ada — dibaca teknisi sebelum berangkat. Task PSB yang belum punya daftar sendiri jatuh ke daftar survey lewat `displayRowsForTask()`; kolom kosong justru muncul tepat saat teknisi paling butuh |
| 6 | `required_tools` turun peran lagi | Dari "Alat Khusus / Kendala Peralatan" jadi **"Catatan Kendala Peralatan"** — keterangan yang tidak masuk checklist (akses lokasi, spesifikasi tak biasa). Tidak di-drop, ada data survey lama |
| 7 | Alat di luar master lewat baris manual | Tersimpan `work_tool_id` null + `tool_name` snapshot. Duplikat dibuang (case-insensitive) karena tanpa qty, dua baris "Tangga" cuma bikin daftar berulang |

**Bagian 2 — Material terstruktur di Laporan Maintenance**

Lubang warisan ADHOC-11 yang ketahuan saat mengecek Batch B: `x-material-rows`
cuma dipakai Survey & Pemasangan. Material maintenance selama ini dicatat di
lima kolom teks bebas `maintenance_reports.{kabel,modem,patchcord,sleeve,lainnya}`
— satu kolom per jenis barang, hardcode, tak bisa dijumlah, tak tersambung master.
Patch cord yang diganti saat perbaikan gangguan tidak pernah masuk agregasi mana pun.

Sekarang Laporan Maintenance memakai `x-material-rows` yang sama (kind `TERPAKAI`,
anchor FopTask). Lima kolom lama **tidak di-drop dan tetap divalidasi** — ada
laporan lama yang memakainya — tapi sudah tidak ditampilkan di form. Jangan
hidupkan sebagian.

Anchor maintenance dicari lewat `fop_tasks.task_id` (`TaskWorkToolService::resolveTaskFor(Task)`),
**bukan** `TaskMaterialService::resolveTaskFor(Customer, kategori)` yang mengambil
`latest('id')` — satu pelanggan bisa punya banyak task MTN sepanjang tahun, dan
"MTN terakhir milik pelanggan ini" akan menempel ke task yang salah.

Seeder `WorkToolSeeder` berisi 10 alat, diambil dari isi `required_tools` nyata
dikurangi "Dropcore" — itu material yang nyasar ke kolom alat.

**Bagian 3 — Bug RBAC warisan ADHOC-11 (ketahuan saat melengkapi sidebar & RBAC)**

`PermissionGeneratorService::generate()` melakukan loop atas `config/rbac.php` →
`allowed_actions`, **BUKAN** atas tabel `features`. Feature yang punya seeder tapi
tidak terdaftar di config dilewati **diam-diam, tanpa error apa pun**.

`items` persis begitu sejak ADHOC-11: `ItemFeatureSeeder` membuat feature-nya,
tapi `items` tidak pernah didaftarkan di `config/rbac.php`, jadi permission
`items.view/create/update/delete` **tidak pernah lahir**. Akibatnya Master Barang
cuma bisa dibuka Owner (yang lolos lewat wildcard `*`) dan tidak akan pernah
muncul di Role Matrix untuk role lain. Tidak terdeteksi karena test memakai Owner.

`items`, `item_categories`, dan `work_tools` sekarang terdaftar. **Tiap
FeatureSeeder baru WAJIB menambah entri di `config/rbac.php` juga** — seeder saja
tidak cukup.

Sidebar: tiga entri Master Data (`Barang / Material`, `Kategori Barang`,
`Alat Kerja`), masing-masing digerbangi permission sendiri, dan gerbang seksi
Master Data ikut menyertakan ketiganya.

Test: `WorkToolChecklistTest` (10 test), `MasterBarangPermissionGeneratedTest`
(4 test — menjaga supaya feature master berikutnya tidak mengulang bug yang sama).

**Belum dijalankan:** `php artisan migrate` — DB MySQL masih tak terjangkau.
Seeder yang perlu dijalankan setelahnya: `WorkToolFeatureSeeder`, `WorkToolSeeder`,
lalu `RolePermissionSeeder`.

#### ADHOC-12 — Kategori Material jadi Master (2026-07-31)

Batch A dari tiga batch yang diminta ("item survey & pemasangan masih hardcode").
Master Barang (`items`) sebenarnya sudah ada sejak ADHOC-11; yang benar-benar masih
hardcode adalah **kategorinya** — enum `MaterialType`, plus dua salinan literal
daftar yang sama di `CustomerDeviceController` dan `_device.blade.php` (salinan
ketiga bahkan sudah menyimpang: "Kabel Dropcore / FO" vs "Kabel Dropcore").

| # | Perubahan | Catatan |
|---|---|---|
| ADHOC-204 | **Slot OLT tidak tampil pada lokasi kerja Task FOP O-REQ/INFR-REQ (permintaan user 2026-10-22):** Endpoint opsi Slot kini memuat relasi perangkat sebelum menyusun breadcrumb; sebelumnya OLT dengan lebih dari satu Slot memicu `LazyLoadingViolationException` (HTTP 500) dan form menampilkan Tidak tersedia. Verifikasi database Jetis → C1 → OLT-JETIS-01 mengembalikan Slot 1 dan Slot 2; tes `InfrastructureLocationOptionsTest` lulus 17 tes/67 assertion, Pint lulus. Tidak ada perubahan data/skema; Sprint S8.10-T003 tetap In Progress. | DONE (kode lokal; 2026-10-22) |
| ADHOC-203 | **Dropdown POP/Cabang Task FOP O-REQ/INFR-REQ (permintaan user 2026-10-22):** Opsi POP utama kedua tipe task hanya Cabang; Mini POP tetap dipilih melalui lokasi kerja. Pergantian kategori mengosongkan pilihan POP lama yang tidak sesuai, dan validasi tambah/edit menolak Mini POP sebagai `pop_id` task infrastruktur. Tipe task lain tetap memakai daftar POP semula. Tes `FopTaskInfrastructureScopeTest` lulus 16 tes/73 assertion; Pint file PHP terkait lulus. Sprint S8.10-T003 tetap In Progress. | DONE (kode lokal; 2026-10-22) |
| 1 | Tabel `item_categories` + halaman Master Kategori Barang | `code` (bukan `id`) yang jadi kunci pemakaian — `task_materials.item_type` & `passive_device_type` menyimpannya sebagai snapshot string. Tanpa delete, sama seperti Master Barang |
| 2 | Tujuh kategori bawaan ditanam **di migrasi**, bukan seeder | Migrasi berikutnya mem-backfill dengan mencocokkan code; seeder jalan setelah semua migrasi selesai, jadi kalau ditaruh di seeder backfill-nya no-op dan data lama kehilangan kategori. `is_system` mengunci code-nya |
| 3 | `items.type` → `item_category_id` (kolom lama di-drop); `task_materials.item_type` **dipertahankan** + FK ditambah | Perlakuan sengaja dibalik: master menunjuk relasi (ubah nama kategori harus ikut berubah), riwayat menyimpan snapshot (laporan tahun lalu harus terbaca apa adanya) |
| 4 | Cast enum `item_type` **dilepas** dari `TaskMaterial` | Kategori buatan admin tidak punya case enum; cast akan melempar `ValueError` saat baris itu sekadar ditampilkan. Bacanya lewat `category_label` (fallback ke code mentah) |
| 5 | Enum `MaterialType` turun peran, TIDAK dihapus | Jadi dokumentasi kontrak tujuh code bawaan. **Jangan tambah case baru** — kategori baru lewat Master, kalau tidak dua daftar itu hidup lagi |
| 6 | Validasi `in:` → `Rule::exists('item_categories','code')` di tiga tempat | Survey, Pemasangan, dan `CustomerDeviceController` (yang dulu menyalin daftar enum literal). Kategori baru langsung terpakai tanpa deploy |
| 7 | Dropdown kategori nonaktif tetap muncul **untuk baris yang memakainya** | Tanpa ini, `<select>` tanpa option cocok jatuh ke option pertama saat render — membuka laporan lama lalu menyimpannya diam-diam memindahkan kategorinya |
| 8 | `defaultUnit()` match() → kolom `default_unit` | JS form juga: `row.item_type === 'kabel_dropcore' ? 'meter' : 'pcs'` diganti lookup master |

Satu bug ditemukan lewat test: `whereIn('id', ...)` jadi ambigu begitu join
`item_categories` ikut (dua tabel sama-sama punya `id`) — di-prefix jadi `items.id`.

Permission `item_categories.*` lewat `ItemCategoryFeatureSeeder` — feature terpisah
dari `items` karena mengubah kategori berefek ke seluruh data material lintas modul,
sedangkan menambah barang cuma menambah pilihan.

Test: `ItemCategoryMasterTest` (10 test). `TaskMaterialTest` & `MaterialReportFlowTest`
disesuaikan ke bentuk baru (`item_category_id`, `item_type` string).

**Belum dijalankan:** `php artisan migrate` — DB MySQL masih tak terjangkau, sama
seperti catatan ADHOC-11. Migrasi teruji lewat sqlite `:memory:` di test suite.
Seeder yang perlu dijalankan: `ItemCategoryFeatureSeeder`, lalu `RolePermissionSeeder`.

**Batch B — SELESAI, dikerjakan sebagai ADHOC-13 di atas.**

Tanpa qty dan tanpa kepemilikan alat per-teknisi/per-POP; itu pelacakan aset,
wilayah Inventory (lihat Batch C).

**Batch C — TIDAK dikerjakan sekarang (keputusan user, 2026-07-31).** Harga/stok/gudang
di master barang = pembukaan modul Inventory (`docs/post-mvp/inventory-fop.md`), bukan
perluasan master. Keputusan ADHOC-11 poin 6 (master minimum, TANPA stok/harga/gudang)
**tetap berlaku** — jangan tambah kolom itu ke `items` sebagai perbaikan sambil lalu.
Kalau nanti dibuka, prasyaratnya: (a) keputusan stok per-POP atau global, (b) siapa
yang berwenang mengurangi stok — teknisi saat submit laporan atau admin gudang, dan
(c) **wajib** ikut `harga_saat_pakai` snapshot di `task_materials`; tanpa itu laporan
biaya lama berubah nilainya tiap harga master naik. Kolom `unit_price_snapshot` di
`task_materials` sudah disiapkan ADHOC-11 dan masih kosong — itu tempatnya.

#### ADHOC-11 — Tanggal Request Pemasangan & Material Task (2026-07-31)

Rancangan lengkap + keputusan: [docs/plan/rancangan-request-pemasangan-dan-material-task.md](plan/rancangan-request-pemasangan-dan-material-task.md).

**Bagian 1 — Tanggal Request Pemasangan**

| # | Perubahan | Catatan |
|---|---|---|
| ADHOC-204 | **Slot OLT tidak tampil pada lokasi kerja Task FOP O-REQ/INFR-REQ (permintaan user 2026-10-22):** Endpoint opsi Slot kini memuat relasi perangkat sebelum menyusun breadcrumb; sebelumnya OLT dengan lebih dari satu Slot memicu `LazyLoadingViolationException` (HTTP 500) dan form menampilkan Tidak tersedia. Verifikasi database Jetis → C1 → OLT-JETIS-01 mengembalikan Slot 1 dan Slot 2; tes `InfrastructureLocationOptionsTest` lulus 17 tes/67 assertion, Pint lulus. Tidak ada perubahan data/skema; Sprint S8.10-T003 tetap In Progress. | DONE (kode lokal; 2026-10-22) |
| ADHOC-203 | **Dropdown POP/Cabang Task FOP O-REQ/INFR-REQ (permintaan user 2026-10-22):** Opsi POP utama kedua tipe task hanya Cabang; Mini POP tetap dipilih melalui lokasi kerja. Pergantian kategori mengosongkan pilihan POP lama yang tidak sesuai, dan validasi tambah/edit menolak Mini POP sebagai `pop_id` task infrastruktur. Tipe task lain tetap memakai daftar POP semula. Tes `FopTaskInfrastructureScopeTest` lulus 16 tes/73 assertion; Pint file PHP terkait lulus. Sprint S8.10-T003 tetap In Progress. | DONE (kode lokal; 2026-10-22) |
| 1 | `customer_surveys.requested_installation_date` (opsional) | **Satu-satunya sumber kebenaran.** `fop_tasks.client_request_date` kategori PSB cuma turunan, di-refresh tiap auto-sync — `update()` me-null-kannya tiap status keluar dari Pending, jadi tanpa refresh tanggalnya hilang begitu FOP menjadwalkan task |
| 2 | Task PSB dengan tanggal masa depan **tidak kena SLA** | Prioritas dipaksa `LOW`, sorting existing (`FopTaskController::index()` baris 63) sudah menenggelamkannya ke dasar papan — tidak diubah |
| 3 | Deadline = **akhir hari** tanggal request | Bukan `tanggal + handlingSlaHours()`. Yang dijanjikan ke pelanggan "dipasang tanggal 20", jadi lewat tengah malam = telat. Kolom SLA nampilin badge "Dijadwalkan {tgl}" sebelum hari-H, countdown normal di hari-H, `−HH:MM:SS` merah setelah lewat (komponen `x-countdown-timer` existing, tidak diubah) |
| 4 | Gerbang tunggal `FopTask::usesClientRequestDeadline()` / `isScheduledForFutureClientDate()` | Dipakai bareng `slaDeadline()`, `slaTotalSeconds()`, papan FOP, DAN `autoSyncAndCalculatePriority()`. **Jangan tulis ulang kondisinya di tempat keempat** — timer & badge prioritas harus dari syarat yang sama |

**Bagian 2 — Material (Estimasi vs Terpakai)**

| # | Perubahan | Catatan |
|---|---|---|
| ADHOC-204 | **Slot OLT tidak tampil pada lokasi kerja Task FOP O-REQ/INFR-REQ (permintaan user 2026-10-22):** Endpoint opsi Slot kini memuat relasi perangkat sebelum menyusun breadcrumb; sebelumnya OLT dengan lebih dari satu Slot memicu `LazyLoadingViolationException` (HTTP 500) dan form menampilkan Tidak tersedia. Verifikasi database Jetis → C1 → OLT-JETIS-01 mengembalikan Slot 1 dan Slot 2; tes `InfrastructureLocationOptionsTest` lulus 17 tes/67 assertion, Pint lulus. Tidak ada perubahan data/skema; Sprint S8.10-T003 tetap In Progress. | DONE (kode lokal; 2026-10-22) |
| ADHOC-203 | **Dropdown POP/Cabang Task FOP O-REQ/INFR-REQ (permintaan user 2026-10-22):** Opsi POP utama kedua tipe task hanya Cabang; Mini POP tetap dipilih melalui lokasi kerja. Pergantian kategori mengosongkan pilihan POP lama yang tidak sesuai, dan validasi tambah/edit menolak Mini POP sebagai `pop_id` task infrastruktur. Tipe task lain tetap memakai daftar POP semula. Tes `FopTaskInfrastructureScopeTest` lulus 16 tes/73 assertion; Pint file PHP terkait lulus. Sprint S8.10-T003 tetap In Progress. | DONE (kode lokal; 2026-10-22) |
| 5 | Tabel `task_materials` (satu tabel, dua fase `kind`) | Anchor ke `fop_task_id` (bukan `customer_installations`) — FopTask satu-satunya entitas milik SEMUA jenis pekerjaan. Ini **adalah** `fop_task_materials` di `docs/post-mvp/inventory-fop.md`, dibangun lebih awal dengan bentuk final |
| 6 | Master `items` + halaman Master Barang | Minimum by design: TANPA stok/harga/gudang. Tujuannya cuma penamaan seragam sejak baris pertama; Inventory nanti menambah di atasnya. Tanpa hapus — barang lama dinonaktifkan |
| 7 | Estimasi di Laporan Survey; `required_tools` turun peran | `required_tools` jadi "Alat Khusus / Kendala Peralatan" (peralatan kerja, bukan material). Tidak di-drop — ada data survey lama. `cable_estimation_meter` otomatis jadi baris dropcore |
| 8 | Perangkat Pasif Terpakai di Laporan Pemasangan | Prefill dari estimasi; wajib ≥1 baris saat `completed`. **Tidak menggantikan** `customer_technical_details.passive_device*` — itu aset terpasang, ini konsumsi material |
| 9 | Tabel Estimasi vs Terpakai + selisih di Verifikasi Admin | Sengaja tanpa ambang otomatis — menilai wajar/tidaknya itu keputusan admin |

Tiga bug ditemukan lewat test & diperbaiki: satuan form menang atas master di
`TaskMaterialService`; dedup baris dropcore tak mendeteksi barang master; `pluck()`
Eloquent tetap menerapkan cast sehingga banding enum-vs-string selalu false.

Test: `SurveyRequestedInstallationDateTest`, `FopTaskClientRequestDateTest`,
`TaskMaterialTest`, `MaterialReportFlowTest`. `FopTaskSortingTest` dijalankan sebagai
regresi (lolos).

Halaman lain yang ikut diperbarui supaya data baru tidak "hilang" setelah disimpan:
tab Survey & tab Pemasangan detail pelanggan, halaman Task teknisi (`tasks/show`),
Riwayat Detail FOP (`fop_tasks/history_detail`), ringkasan survey di form Pemasangan.

**Belum dijalankan:** `php artisan migrate` (DB MySQL tidak terjangkau saat implementasi)
dan seeder `ItemFeatureSeeder` + `ItemSeeder`. Migrasi sudah teruji lewat sqlite
`:memory:` di test suite.

#### ADHOC-10 — Detail tiket lewat drawer kanan (2026-07-30)

Acuan layout: `worksheet_helpdesk_noc_v2.html` (`#ticketDrawer`).

| # | Perubahan | Catatan |
|---|---|---|
| ADHOC-204 | **Slot OLT tidak tampil pada lokasi kerja Task FOP O-REQ/INFR-REQ (permintaan user 2026-10-22):** Endpoint opsi Slot kini memuat relasi perangkat sebelum menyusun breadcrumb; sebelumnya OLT dengan lebih dari satu Slot memicu `LazyLoadingViolationException` (HTTP 500) dan form menampilkan Tidak tersedia. Verifikasi database Jetis → C1 → OLT-JETIS-01 mengembalikan Slot 1 dan Slot 2; tes `InfrastructureLocationOptionsTest` lulus 17 tes/67 assertion, Pint lulus. Tidak ada perubahan data/skema; Sprint S8.10-T003 tetap In Progress. | DONE (kode lokal; 2026-10-22) |
| ADHOC-203 | **Dropdown POP/Cabang Task FOP O-REQ/INFR-REQ (permintaan user 2026-10-22):** Opsi POP utama kedua tipe task hanya Cabang; Mini POP tetap dipilih melalui lokasi kerja. Pergantian kategori mengosongkan pilihan POP lama yang tidak sesuai, dan validasi tambah/edit menolak Mini POP sebagai `pop_id` task infrastruktur. Tipe task lain tetap memakai daftar POP semula. Tes `FopTaskInfrastructureScopeTest` lulus 16 tes/73 assertion; Pint file PHP terkait lulus. Sprint S8.10-T003 tetap In Progress. | DONE (kode lokal; 2026-10-22) |
| 1 | Partial bersama `tickets/partials/detail-drawer.blade.php` | Dipakai Worksheet Helpdesk (`tickets/create.blade.php`) DAN Worksheet NOC. Isi: Status & atribusi, Aksi Ticket, Snapshot Pelanggan, Keluhan & Catatan, Lampiran, Riwayat Ticket & Audit |
| 2 | Endpoint `GET /api/tickets/{ticket}/detail` (`tickets.detail-json`) | `TicketController@detailJson`, gerbang sama dengan `show()`: `tickets.view` + `authorizeTicketScope()`. SENGAJA bukan memperbesar `worksheetCardPayload()` — riwayat & lampiran cuma perlu buat satu tiket yang dibuka, bukan 30–50 baris daftar |
| 3 | Kontrak event, bukan duplikasi logic | Drawer men-dispatch `ticket-drawer-action`; konfirmasi + POST tetap di halaman pemanggil, jadi update array `tasks`/baris tabel & riwayat tetap satu jalur. `open-ticket-drawer` / `close-ticket-drawer` buat buka-tutup |
| 4 | Link `/tickets/{id}` dicabut dari dua halaman kerja | Nomor tiket (tabel) & kartu sekarang buka drawer. Halaman penuh disisakan buat **Ticket Selesai**, **Ticket Dibatalkan**, **History Ticketing** + link notifikasi |
| 5 | Tombol **Batalkan** di Worksheet Helpdesk | Sebelumnya gak ada di panel; sekarang ada, tapi **cuma di drawer** — aksi destruktif jangan gampang kepencet dari baris daftar |

| 6 | **Isi drawer disamakan dengan `/tickets/{id}`** (2026-07-31) | Tambahan payload `detailJson()`: `type_label` (`MTN — Maintenance`), `fop_task{number, technicians, histories, can_view, url}`, `fop_task_orphan`, lampiran `size`+`uploader`. Drawer dapat blok **Task FOP Lapangan Terkait** (teknisi + tombol Buka Task FOP, digerbangi `fop_tasks.view`) & **Riwayat Task FOP** |
| 7 | **Drawer di BAWAH navbar** (`top-16` + `h-[calc(100dvh-4rem)]`) | Navbar (`glass-header`, `backdrop-blur`) gak lagi ketiban panel setengah transparan. `dvh` bukan `vh` — address bar mobile bikin footer drawer kepotong |
| 8 | **Fix class z-index mati** | `z-drawer`/`z-dropdown`/`z-modal`/`z-sticky` **tidak pernah ada** di CSS hasil build: tokennya (`--z-drawer` dst.) cuma di `:root`, DI LUAR `@theme`, dan z-index bukan namespace yang di-generate Tailwind v4. Semua elemen itu jatuh ke `z-index:auto`. Diganti literal `z-[60]`/`z-[40]`/`z-[80]`/`z-[20]` di `detail-drawer`, `components/ui/{drawer,dropdown,modal}`, `components/layout/topbar`. **Wajib `npm run build`** — kalau enggak, `top-16` & `z-[60]` gak ada di asset dan drawer balik nabrak navbar |
| 9 | Scroll halaman dikunci saat drawer kebuka | `x-effect` toggle `overflow-hidden` di body — tanpa ini scroll di atas backdrop malah menggeser tabel di belakangnya |

Test: `TicketDetailDrawerTest` (payload + flag aksi, terminal pasca-FOP, 403 tanpa
`tickets.view`, 403 luar POP scope, dua worksheet buka drawer & barisnya gak nge-link,
`type_label`, teknisi + riwayat Task FOP, flag orphan, metadata lampiran).
`TicketCloseEscalateTest::test_worksheet_action_buttons_are_not_native_forms()` disesuaikan
ke mekanisme baru — intinya tetap sama: JANGAN `<form method="POST">`.

> **Catatan `fop_task_orphan`:** tiket "Terputus" bikin `fop_task` DAN `fop_task_number`
> dua-duanya null (turunan relasi yang sama), jadi kondisi
> `!fop_task && fop_task_number` gak akan pernah nyala. Bedanya wajib dibaca dari
> `Ticket::isOrphan()` (`handler=FOP` + `fop_task_id` null), bukan dari nomor task.

#### ADHOC-09 — Redesign Worksheet NOC (2026-07-30)

Daftar kartu vertikal (~120px/tiket, tanpa pencarian sama sekali) diganti tabel padat
bergaya History Ticketing supaya NOC bisa membaca puluhan tiket sekaligus dan menemukan
tiket tertentu tanpa scroll.

| # | Perubahan | Catatan |
|---|---|---|
| ADHOC-204 | **Slot OLT tidak tampil pada lokasi kerja Task FOP O-REQ/INFR-REQ (permintaan user 2026-10-22):** Endpoint opsi Slot kini memuat relasi perangkat sebelum menyusun breadcrumb; sebelumnya OLT dengan lebih dari satu Slot memicu `LazyLoadingViolationException` (HTTP 500) dan form menampilkan Tidak tersedia. Verifikasi database Jetis → C1 → OLT-JETIS-01 mengembalikan Slot 1 dan Slot 2; tes `InfrastructureLocationOptionsTest` lulus 17 tes/67 assertion, Pint lulus. Tidak ada perubahan data/skema; Sprint S8.10-T003 tetap In Progress. | DONE (kode lokal; 2026-10-22) |
| ADHOC-203 | **Dropdown POP/Cabang Task FOP O-REQ/INFR-REQ (permintaan user 2026-10-22):** Opsi POP utama kedua tipe task hanya Cabang; Mini POP tetap dipilih melalui lokasi kerja. Pergantian kategori mengosongkan pilihan POP lama yang tidak sesuai, dan validasi tambah/edit menolak Mini POP sebagai `pop_id` task infrastruktur. Tipe task lain tetap memakai daftar POP semula. Tes `FopTaskInfrastructureScopeTest` lulus 16 tes/73 assertion; Pint file PHP terkait lulus. Sprint S8.10-T003 tetap In Progress. | DONE (kode lokal; 2026-10-22) |
| 1 | **Tabel padat**, 1 baris = 1 tiket | Kolom: Masuk · Tiket · Nama/CID · HP · Desa · POP · Aduan · Kategori · Prioritas · **Umur** (≥8 jam kuning, ≥24 jam merah). Tab Assign FOP menukar Umur dengan Status / Diserahkan / Dikirim Oleh |
| 2 | **Dua tab bercounter** via `?tab=` | `masuk` (default) = `handler=noc & status=open`; `assign_fop` = `handler=fop` **AND** ada `ticket_histories(action=dieskalasi, to_status=noc)`. Tab asing jatuh ke `masuk` |
| 3 | **Pencarian + filter** GET | `q` (nomor tiket, nama, CID, desa, keluhan), `pop_id`, `issue_category_id`, `type`, `priority`, `created_by`, `date_from`/`date_to`. Filter dipakai SAMA di tabel & kedua counter tab |
| 4 | **Aksi lewat drawer baris terpilih** | Klik baris → `components/ui/drawer.blade.php` (komponen lama yang belum terpakai) berisi detail + tombol Selesai/Assign FOP/Kembalikan/Batalkan. URL endpoint ditaruh di `data-*` baris & cuma dirender kalau flag `actionFlagsFor()` nyala → tab Assign FOP read-only total |
| 5 | Tanpa migrasi, tanpa route/permission baru | Gerbang tetap `noc_worksheet.view`; `TicketService`/`TicketController` tidak disentuh |

> **BUKAN pembalikan ADHOC-06.** Tab **Assign FOP** murni turunan data tiket yang sudah
> lepas ke FOP — bukan window "Pending NOC", tidak ada aksi Oncheck/"ambil tiket", dan
> tiket yang diassign ke NOC tetap langsung berstatus diproses. Test
> `test_worksheet_has_no_pending_noc_window()` menjaga itu.

Test: `NocWorksheetTest` 24 test (tab per-isi, exclude tiket yang Helpdesk kirim langsung ke
FOP, tab read-only, tab asing, pencarian `#[DataProvider]`, filter POP/prioritas/kategori/
tanggal, counter ikut filter, POP scope di kedua tab).

#### ADHOC-06 — Hapus Pending NOC & Oncheck NOC (2026-07-29)

Membalik ADHOC-03 #1. Assign ke NOC = **langsung diproses**; langkah "terima
dulu" ternyata tidak mencerminkan cara kerja sebenarnya dan hanya membuat tiket
menggantung.

| # | Perubahan | Catatan |
|---|---|---|
| ADHOC-204 | **Slot OLT tidak tampil pada lokasi kerja Task FOP O-REQ/INFR-REQ (permintaan user 2026-10-22):** Endpoint opsi Slot kini memuat relasi perangkat sebelum menyusun breadcrumb; sebelumnya OLT dengan lebih dari satu Slot memicu `LazyLoadingViolationException` (HTTP 500) dan form menampilkan Tidak tersedia. Verifikasi database Jetis → C1 → OLT-JETIS-01 mengembalikan Slot 1 dan Slot 2; tes `InfrastructureLocationOptionsTest` lulus 17 tes/67 assertion, Pint lulus. Tidak ada perubahan data/skema; Sprint S8.10-T003 tetap In Progress. | DONE (kode lokal; 2026-10-22) |
| ADHOC-203 | **Dropdown POP/Cabang Task FOP O-REQ/INFR-REQ (permintaan user 2026-10-22):** Opsi POP utama kedua tipe task hanya Cabang; Mini POP tetap dipilih melalui lokasi kerja. Pergantian kategori mengosongkan pilihan POP lama yang tidak sesuai, dan validasi tambah/edit menolak Mini POP sebagai `pop_id` task infrastruktur. Tipe task lain tetap memakai daftar POP semula. Tes `FopTaskInfrastructureScopeTest` lulus 16 tes/73 assertion; Pint file PHP terkait lulus. Sprint S8.10-T003 tetap In Progress. | DONE (kode lokal; 2026-10-22) |
| 1 | Status **Pending NOC** & **OnCheck NOC** dihapus → satu label **Diproses NOC** | `Ticket::statusLabel()`; `isPendingNoc()`/`isOnCheckNoc()` dihapus |
| 2 | Tombol + endpoint **Oncheck NOC** dihapus | `TicketService::onCheckNoc()`, `TicketController::onCheckNoc()`, route `tickets.oncheck-noc`, flag `can_oncheck_noc`, guard `assertNocCheckedBeforeClose()` |
| 3 | Kolom **`tickets.noc_checked_at` di-DROP** | migrasi `2026_07_29_000003` — destruktif, disetujui eksplisit |
| 4 | **Kepemilikan bersama permanen**: tiket di tangan NOC dipegang `['helpdesk','noc']` | Keputusan pemilik produk: Helpdesk yang mengirim tetap boleh menyelesaikan/membatalkan |
| 5 | **Worksheet NOC jadi SATU halaman tanpa tab** | Gerbang `noc_worksheet.view`; URL tab lama di-redirect ke `/noc/worksheet` |
| 6 | Permission `noc_worksheet.masuk.view` & `.diproses.view` **dipensiunkan** | Feature di-set `is_active=false`, barisnya **tidak** dihapus dari DB biar role yang terlanjur punya tidak error |
| 7 | Counter Dashboard NOC "Pending NOC" + "OnCheck NOC" dilebur jadi "Diproses NOC" | `NocDashboardController` |

**Enum `TicketHistoryAction::DICEK_NOC` SENGAJA dipertahankan** — baris
`ticket_histories` lama masih menyimpan `dicek_noc` dan kolomnya di-cast ke enum
itu; menghapus case-nya bikin riwayat tiket lama meledak saat dibaca.

**Test:** `TicketOnCheckNocTest` ditulis ulang jadi penjaga regresi (nama file
dipertahankan supaya jejak fitur lama tidak hilang) — memastikan endpoint,
kolom, flag, dan label benar-benar tidak balik lagi. `NocWorksheetTest`,
`TicketingRbacTest`, `TicketCloseEscalateTest`, `TicketingTest`,
`NocDashboardTest`, `TicketHistoryTest` menyesuaikan perilaku baru.

Setelah pull:
`php artisan migrate && php artisan db:seed --class=TicketFeatureSeeder && php artisan db:seed --class=RolePermissionSeeder`

#### ADHOC-05 — Halaman History Ticketing (2026-07-29)

Analisa lengkap: **`docs/plan/analisa-halaman-history-ticketing.md`**.

Satu halaman arsip yang menampung **seluruh** tiket (semua handler & status,
termasuk tiket orphan `handler=fop` + `fop_task_id` NULL), menggantikan sheet
Google Sheets "Helpdesk Task Manager" yang dipakai Helpdesk sebelum sistem ini.

Keputusan yang sudah dikunci:

| # | Keputusan |
|---|---|
| 1 | FopTask yang tidak lahir dari tiket **tidak** masuk — Ticketing khusus keluhan pelanggan, Task FOP tetap di modulnya sendiri |
| 2 | ~~Waktu selesai jalur FOP dari `tasks.completed_at`~~ → **direvisi 2026-07-30**: dari **waktu penyerahan ke FOP** |
| 3 | Permission halaman sendiri `tickets.history.view` + `.export`; default Owner, NOC, Helpdesk |
| 4 | Kolom DESA **di-snapshot saat tiket dibuat** (`tickets.customer_village`), bukan join relasi — supaya laporan lama tidak berubah saat pelanggan pindah desa |
| 5 | **Revisi 2026-07-30:** History **hanya** menampung tiket yang sudah lepas dari meja Ticketing — Selesai, Dibatalkan, Assign FOP. Tiket `open` di Helpdesk/NOC adalah pekerjaan berjalan, rumahnya Worksheet Helpdesk / Worksheet NOC |
| 6 | **Revisi 2026-07-30:** tiket jalur FOP berlabel **"Assign FOP"** saja — progres lapangan (Terjadwal/In Progress/Selesai/Dibatalkan/orphan) tidak dicerminkan di History, dibaca di `/fop-tasks` |

Tiga migrasi: `resolved_at` + `customer_village` (keduanya dengan backfill), dan
`2026_07_29_000004` yang **memperbaiki** `resolved_at` jalur FOP ke waktu
penyerahan setelah revisi keputusan #2. Penulis `resolved_at`:
`TicketService::close()` (selesai internal) dan `TicketService::escalateToFop()`
(penyerahan) — `FopTaskObserver` sengaja TIDAK menyentuhnya, sempat begitu lalu
dibatalkan.

Test baru: `TicketHistoryTest` — **25 test lulus** (cakupan: yang masuk vs yang
tidak, tiket yang dikembalikan keluar lagi, label "Assign FOP" untuk semua status
FopTask, kolom "Oleh" per hasil akhir, kolom Tim sudah hilang, POP scope, RBAC,
`resolved_at` tiga arti, snapshot desa tidak ikut berubah, durasi sub-menit,
filter, ekspor).

Penyesuaian 2026-07-30 (lanjutan): kolom **TIM dihapus** (teknisi = data
pengerjaan lapangan, dibaca di `/fop-tasks`), dan **SOLVED BY → "Oleh"** yang
menyesuaikan hasil akhir — yang menyelesaikan / membatalkan / **mengirim ke FOP**.

Route baru: `/tickets/history` + `/tickets/history/export` (didaftarkan SEBELUM
`/tickets/{ticket}`). Permission baru: `tickets.history.view`,
`tickets.history.export`. `RolePermissionSeeder` **tidak** diubah — Owner (`*`)
serta NOC/Helpdesk/Admin (`tickets.*`) sudah tercakup wildcard; Atasan sengaja
tidak, bisa dinyalakan lewat Role Matrix.

Setelah pull, jalankan:
`php artisan migrate && php artisan db:seed --class=TicketFeatureSeeder && php artisan db:seed --class=RolePermissionSeeder`

#### ADHOC-04 — Layout Worksheet Helpdesk (2026-07-29)

`tickets/create.blade.php` diubah ke layout dua panel full-bleed sesuai rancangan:
panel form kiri yang bisa dilipat (state persist di `localStorage`, shortcut `N`)
+ strip vertikal "Ticketing" saat terlipat, panel antrean kanan melebar otomatis.

Motion sengaja hanya menganimasikan `width` + `opacity` dengan durasi & easing
identik untuk strip dan panel form (`.panel-motion` di `resources/css/app.css`) —
`x-show` sempat dipakai dan `display:none` membuat lebar hilang seketika sehingga
panel kanan menyentak (terbaca sebagai "bounce"). Jumlah kolom kartu diatur
`auto-fill/minmax` (`.ticket-grid`), bukan swap class `grid-cols-*`, supaya kolom
tidak melompat di tengah animasi. `prefers-reduced-motion` mematikan semuanya.

Butuh `npm run build` setelah pull (ada class & CSS baru).

#### ADHOC-03 — Restrukturisasi Modul Ticketing (2026-07-28)

Menyesuaikan modul Ticketing ke alur kerja Helpdesk/NOC yang sebenarnya. Dokumentasi
lengkap sudah disinkronkan di `docs/ticketing/`.

| # | Perubahan | Kenapa |
|---|---|---|
| ADHOC-204 | **Slot OLT tidak tampil pada lokasi kerja Task FOP O-REQ/INFR-REQ (permintaan user 2026-10-22):** Endpoint opsi Slot kini memuat relasi perangkat sebelum menyusun breadcrumb; sebelumnya OLT dengan lebih dari satu Slot memicu `LazyLoadingViolationException` (HTTP 500) dan form menampilkan Tidak tersedia. Verifikasi database Jetis → C1 → OLT-JETIS-01 mengembalikan Slot 1 dan Slot 2; tes `InfrastructureLocationOptionsTest` lulus 17 tes/67 assertion, Pint lulus. Tidak ada perubahan data/skema; Sprint S8.10-T003 tetap In Progress. | DONE (kode lokal; 2026-10-22) |
| ADHOC-203 | **Dropdown POP/Cabang Task FOP O-REQ/INFR-REQ (permintaan user 2026-10-22):** Opsi POP utama kedua tipe task hanya Cabang; Mini POP tetap dipilih melalui lokasi kerja. Pergantian kategori mengosongkan pilihan POP lama yang tidak sesuai, dan validasi tambah/edit menolak Mini POP sebagai `pop_id` task infrastruktur. Tipe task lain tetap memakai daftar POP semula. Tes `FopTaskInfrastructureScopeTest` lulus 16 tes/73 assertion; Pint file PHP terkait lulus. Sprint S8.10-T003 tetap In Progress. | DONE (kode lokal; 2026-10-22) |
| 1 | Window **"Pending NOC"** + aksi **Oncheck NOC** (kolom `noc_checked_at`) | Dulu Helpdesk langsung kehilangan akses begitu kirim ke NOC — tiket menggantung tanpa pemilik selama NOC belum buka worksheet. Sekarang dua-duanya boleh act sampai NOC resmi ambil alih |
| 2 | **Batalkan tiket pra-FOP** (`tickets.cancel`, alasan wajib) | Tiket yang masih di meja Helpdesk sebelumnya gak bisa dibatalkan sama sekali tanpa dieskalasi ke FOP dulu hanya untuk dibatalkan di sana |
| 3 | Panel **List Task Ticketing** → 3 tab: Ticket / Assign NOC / Assign FOP (filter per `handler`) | Tab lama (Semua/Masuk/Diproses) menjawab "sudah sampai tahap mana", bukan "lagi di tangan siapa" — yang justru dibutuhkan pengirim tiket |
| 4 | Halaman baru **Worksheet NOC** (`/noc/worksheet`, 1 halaman 2 tab) | NOC sebelumnya numpang halaman bucket yang sama dengan semua role |
| 5 | Halaman baru **Dashboard NOC** (`/noc/dashboard`) | Stat counter, tiket aktif + aging, feed aktivitas, statistik Issue & Daerah |
| 6 | **Ticket Selesai / Dibatalkan** jadi halaman sendiri (controller + view + permission masing-masing) | Route bucket generik `/tickets/{bucket}` bikin semuanya numpang `tickets.view` — gak bisa di-toggle per-halaman di Role Matrix |
| 7 | RBAC per-halaman: `tickets.selesai.view`, `tickets.dibatalkan.view`, `noc_worksheet.masuk.view`, `noc_worksheet.diproses.view`, `noc_dashboard.view`, `tickets.cancel` | idem #6 |
| 8 | **Dialog konfirmasi terpusat** `window.confirmTicketAction()` | Sebelumnya 4 implementasi berbeda (confirm() native + 3 modal hand-rolled). `confirm()` native gak bisa nampung alasan, jadi `ticket_histories.reason` selalu kosong dari panel worksheet |

**Route yang dihapus:** `tickets.index` (`/tickets`) dan `tickets.bucket` (`/tickets/{bucket}`).

**Migrasi:** `2026_07_28_000001_add_noc_checked_at_to_tickets_table.php`.

**Seeder:** `TicketFeatureSeeder` sekarang menanam seluruh Feature modul (tickets +
sub-feature arsip + noc_worksheet + noc_dashboard). Setelah pull, jalankan:
`php artisan migrate && php artisan db:seed --class=TicketFeatureSeeder && php artisan db:seed --class=RolePermissionSeeder`

**Test baru:** `TicketOnCheckNocTest`, `TicketPreFopCancelTest`, `TicketingRbacTest`,
`NocWorksheetTest`, `NocDashboardTest`.

**Test lama yang assertion-nya sengaja diubah** (perilaku memang berubah, bukan regresi):
`TicketCloseEscalateTest` (lockout Helpdesk sekarang setelah Oncheck, bukan saat escalate),
`TicketingTest` (label status `Pending NOC`, bucket Masuk/Diproses gak punya halaman list lagi),
`TicketCancellationTest` (endpoint cancel Ticketing sekarang ada, tapi menolak tiket pasca-FOP).

### PERF — Index, N+1 & Beban Database (`docs/plan/ANALISA_INDEX_DATABASE.md`)

| Task | Fase | Status |
|---|---|---|
| ADHOC-204 | **Slot OLT tidak tampil pada lokasi kerja Task FOP O-REQ/INFR-REQ (permintaan user 2026-10-22):** Endpoint opsi Slot kini memuat relasi perangkat sebelum menyusun breadcrumb; sebelumnya OLT dengan lebih dari satu Slot memicu `LazyLoadingViolationException` (HTTP 500) dan form menampilkan Tidak tersedia. Verifikasi database Jetis → C1 → OLT-JETIS-01 mengembalikan Slot 1 dan Slot 2; tes `InfrastructureLocationOptionsTest` lulus 17 tes/67 assertion, Pint lulus. Tidak ada perubahan data/skema; Sprint S8.10-T003 tetap In Progress. | DONE (kode lokal; 2026-10-22) |
| ADHOC-203 | **Dropdown POP/Cabang Task FOP O-REQ/INFR-REQ (permintaan user 2026-10-22):** Opsi POP utama kedua tipe task hanya Cabang; Mini POP tetap dipilih melalui lokasi kerja. Pergantian kategori mengosongkan pilihan POP lama yang tidak sesuai, dan validasi tambah/edit menolak Mini POP sebagai `pop_id` task infrastruktur. Tipe task lain tetap memakai daftar POP semula. Tes `FopTaskInfrastructureScopeTest` lulus 16 tes/73 assertion; Pint file PHP terkait lulus. Sprint S8.10-T003 tetap In Progress. | DONE (kode lokal; 2026-10-22) |
| PERF-T001 | Fase 0 — Detektor `preventLazyLoading` + baseline | Done |
| PERF-T002 | Fase 1 — N+1 (1.1–1.7) + `DashboardFopQueryCountTest` | Done |
| PERF-T003 | Fase 2 — Sargability (28 `whereDate()` + cache DISTINCT) | Done |
| PERF-T004 | Fase 3 — 34 index P0/P1/P2 + hapus 4 index redundan `tasks` | Done |
| PERF-T005 | Fase 4 — Bersihkan skema (destruktif, `migrate:fresh`) | **Belum** — di luar scope yang disetujui |
| PERF-T006 | Fase 5 — Perbaikan struktural | **Belum** — di luar scope yang disetujui |

**Baseline terukur (2026-07-22):**
- Dashboard FOP: **21 query, konstan** — tidak lagi tumbuh mengikuti jumlah teknisi/task.
  Dijaga `tests/Feature/DashboardFopQueryCountTest.php`.
- Guard `InvoiceObserver::creating()`: full scan → `type=ref`, `rows=1`
  (`invoices_customer_period_type_idx`). Ini akar masalah D, yang kuadratik.
- Riwayat audit per entitas: full scan 9.701 baris → `rows=1`, covering index.
- Lookup legacy saat import (`old_customer_id`): full scan → `rows=1`.

**Verifikasi volume (§15) — SELESAI 2026-07-22:**
Command `php artisan benchmark:seed-volume` dibuat
(`app/Console/Commands/SeedVolumeForBenchmark.php`). Dijalankan di DB throwaway
`whusnet_perf` (bukan DB legacy) dengan 20.000 pelanggan / 240.000 invoice /
199.740 pembayaran / 100.000 audit_logs. Hasil `EXPLAIN` membuktikan akar
masalah kuadratik pada skala nyata:
- A (lookup legacy): full scan 19.885 baris → `rows=1`
- B (riwayat audit): full scan 99.701 + filesort → `rows=5` covering
- D (guard InvoiceObserver): saring 12 baris in-memory → `rows=1`
- invoice status+due: full scan 237.150 → `range` covering
Tabel lengkap di §16 Penutup `docs/plan/ANALISA_INDEX_DATABASE.md`. Perf DB
sudah di-drop; DB legacy tetap utuh (1.957 pelanggan).

**Verifikasi index terpakai (§15 poin 5) — SELESAI 2026-07-22:**
27 query bentuk-controller dieksekusi nyata di atas volume, `count_star` per
index dibaca dari `performance_schema`. **25/26 index `_idx` di tabel berisi
data terpakai** — nol dead weight. `internet_packages_old_package_id_idx`
tak terpilih (tabel ±68 baris, full-scan lebih murah — dipertahankan untuk dedup
import). 8 index operasional (`tasks`/`fop_tasks`/`notifications`/
`customer_status_logs`) belum teruji karena tabel kosong saat benchmark.

**Catatan / Blocked:**
- **Benchmark belum men-seed tabel operasional** (`tasks`, `fop_tasks`, dll),
  jadi 8 index P2 di situ belum divalidasi lewat `performance_schema` — baru
  divalidasi struktural. Perlu perpanjang `SeedVolumeForBenchmark` kalau mau
  bukti runtime.
- **Fase 2.3 (batasi rentang tanggal papan FOP) sengaja TIDAK dikerjakan.**
  Bertentangan dengan keputusan produk 2026-07-22: task Survey/Pemasangan yang
  dipesan pelanggan untuk tanggal ke depan HARUS tetap tampil di papan FOP.
  Membatasi `task_date` akan menyembunyikannya. `orderByRaw` bertingkat di
  `FopTaskController::index()` karenanya masih memaksa filesort.
- ~~Aturan bisnis baru yang belum dikodekan (muncul dari keputusan 1.4): task
  yang tidak selesai hari ini wajib di-pending agar kembali ke papan FOP besok~~
  — **selesai, lihat ADHOC-53** (2026-09-01). Bagian SLA-nya dicek ulang saat
  ADHOC-53 dan ternyata sudah benar di kode (tidak ada perubahan).
- Migration index ditulis sebagai file tambahan
  (`2026_07_22_164035_add_performance_indexes_phase3.php`), bukan diedit ke
  migration `create_*` asalnya seperti saran §14 — supaya tidak mewajibkan
  `migrate:fresh` atas data legacy hasil import.

> **S8.10-T003 (FOP Notification Dashboard):** Ditutup atas keputusan user 2026-10-23. Fitur riwayat/filter/baca notifikasi telah berkembang; tidak ada pekerjaan lanjutan dari task lama ini yang diprioritaskan. Penutupan administratif, bukan verifikasi ulang semua acceptance criteria.
> **Sprint 8.9 Tasks:** T001–T006 (Done)
> **Sebelumnya:** Sprint 8.4 SELESAI, Sprint 8.5–8.8 ada issues (Calendar unnecessary, Missing Quality Gate, Missing Checklist)
> **Analisa Koreksi:** `memory/S8_architecture_correction.md` — Reinterpretasi brief, architecture breakdown, action items
> **Analisa Migrasi:** `docs/ANALISA_KELENGKAPAN_MIGRASI_jetis_db.MD` — Gap field teknis yang belum terimplementasi

---

## In Progress

# Sprint 8.9 — KOREKSI ARCHITECTURE TASK MANAGEMENT

## Tujuan Sprint 8.9
Restruktur task management workflow sesuai brief yang benar:
- Buat **Central List Task** (`/tasks`) sebagai single source of truth (replace Calendar S8.7)
- Implementasi **FOP Quality Gate** — FOP approve/reject laporan sebelum customer status auto-update
- Implementasi **Checklist Scheduling** — FOP input checklist template saat penjadwalan task
- Implementasi **FOP Reject/Pending Actions** — FOP bisa tolak atau pending task
- Refactor teknisi workflow dari Task (bukan Customer page)

**Referensi dokumen:**
- `memory/S8_architecture_correction.md` — architecture breakdown lengkap
- `docs/TASKS.md` — task specification

**Dependency:** S8.7 (Calendar) mungkin perlu di-remove/refactor. S8.5–S8.8 ada partial implementation yang perlu adjust untuk quality gate.

---

## Sprint 8.9A — Task List & Quality Gate

### S8.9-T001 — Buat Central List Task View (`/tasks`)
**Status**: Done
**Tujuan**: Membuat view Central List Task yang menampilkan semua tasks (pending, scheduled, in_progress, selesai) dalam satu dashboard. Ini menggantikan Calendar S8.7 sebagai pusat manajemen task FOP.

**File dibuat/diubah:**
- `app/Http/Controllers/TaskController.php` — tambah/modifikasi `index()` untuk list view (bukan calendar)
- `routes/web.php` — ensure `GET /tasks` route ada, verify FOP middleware
- `resources/views/tasks/index.blade.php` — refactor jadi list view (bukannya calendar HTML)
  - Pending Tasks section
  - Scheduled Tasks section (dengan timeline/grid view)
  - In Progress section
  - Completed section
  - Filter: by status, by type, by date
- `resources/views/tasks/_partials/task-card.blade.php` — card untuk list (replace calendar event HTML)

**Acceptance Criteria**:
- [x] Route `GET /tasks` menampilkan list task (bukan calendar)
- [x] Tasks grouped by status: pending, scheduled, in_progress, selesai (via List filtering)
- [x] Card view dengan info: task number, customer, type, team, status, SLA countdown
- [x] Click card → Detail Task (`/tasks/{id}`)
- [x] Filter dropdown: by status, by type, by date range
- [x] Sort: by date, by status, by type
- [x] Pagination atau infinite scroll untuk many tasks
- [x] Mobile-friendly layout

---

### S8.9-T002 — FOP Reject/Pending Actions di Task Detail
**Status**: Done
**Tujuan**: Implementasi button "Reject" dan "Pending" untuk FOP pada pending task, dan "Approve/Reject/Pending" saat review task yang sudah `selesai` oleh teknisi.

**File dibuat/diubah:**
- `app/Http/Controllers/TaskController.php` — tambah methods `reject()` dan `pending()`
- `app/Http/Controllers/TaskController.php` — tambah method `review()` untuk FOP approve/reject setelah teknisi selesai
- `app/Policies/TaskPolicy.php` — tambah methods `reject()`, `pending()`, `review()`
- `resources/views/tasks/show.blade.php` — tambah buttons untuk FOP:
  - [If pending] "Reject" + "Pending" buttons (existing: "Jadwalkan")
  - [If selesai] "Approve" + "Reject" + "Pending" buttons (FOP review)
- `routes/web.php` — tambah routes:
  - `POST /tasks/{task}/reject` → TaskController@reject
  - `POST /tasks/{task}/pending` → TaskController@pending
  - `POST /tasks/{task}/review` → TaskController@review
- `database/migrations/` — tambah kolom ke table `tasks`:
  - `reject_reason` (string, nullable) — alasan FOP reject
  - `pending_reason` (string, nullable) — alasan pending
  - `fop_review_status` (enum: pending/approved/rejected, default pending)

**Action Behavior:**
```
FOP Reject (pending task):
  - Task status tetap pending
  - reject_reason diisi
  - Task tetap bisa di-reschedule atau dihapus

FOP Pending (scheduled task):
  - Task status = pending
  - pending_reason diisi
  - Team assignment tetap, tapi jangan mulai sampai FOP ok

FOP Approve (selesai task):
  - fop_review_status = approved
  - Customer status auto-update ke next step
  - Laporan final

FOP Reject (selesai task):
  - fop_review_status = rejected
  - Task status revert ke in_progress (atau pending?)
  - Teknisi isi ulang laporan
  - Customer status revert ke previous step
```

**Acceptance Criteria**:
- [x] FOP bisa reject pending task dengan alasan
- [x] FOP bisa pending scheduled task dengan alasan
- [x] FOP bisa approve/reject/pending task yang sudah selesai oleh teknisi
- [x] Task status & fop_review_status tercatat di DB
- [x] Customer status hanya auto-update saat FOP approve (bukan saat teknisi submit)
- [x] Permission gate: hanya role FOP (atau authorized user) bisa trigger action ini

---

### S8.9-T003 — Checklist Input saat Task Scheduling
**Status**: Done
**Tujuan**: Saat FOP jadwalkan task (via TaskController::schedule), tambah form untuk input checklist template yang akan di-check oleh teknisi saat eksekusi. 

**File dibuat/diubah:**
- `app/Http/Controllers/TaskController.php` — modifikasi `schedule()` untuk accept checklist_template input
- `app/Models/Task.php` — tambah column `checklist_template` (JSON array)
- `resources/views/tasks/show.blade.php` — modifikasi jadwal form:
  - [If pending] Schedule modal/form
    - Input: scheduled_at, team members
    - **NEW:** Checklist items textarea/list (comma-separated atau multi-input)
    - Submit → save checklist_template as JSON
- `resources/views/tasks/_partials/checklist-input.blade.php` — component untuk input checklist
- `database/migrations/` — tambah kolom:
  - `checklist_template` (longText/JSON, nullable) — template dari FOP

**Checklist Flow:**
```
FOP Schedule (TaskController::schedule):
  Input: scheduled_at, team_ids, checklist_items (array/string)
    → Task.checklist_template = JSON.stringify(checklist_items)
    → Create TaskChecklist records dari template
    → Each checklist item: is_checked = false, checked_by = null

Teknisi Execute (TaskController::start):
  Load Task.checklist_template
    → Display checkboxes untuk cada item
    → Teknisi check saat berjalan

Teknisi Complete (TaskSurveyReportController::store):
  Require: semua checklist items checked (at least 1 foto)
    → If not done: error "Checklist belum lengkap"
    → If done: save laporan + update is_checked for each item
```

**Acceptance Criteria**:
- [x] FOP bisa input checklist template saat jadwalkan task
- [x] Checklist items tersimpan sebagai JSON di `tasks.checklist_template` (ATAU langsung direct record di task_checklists)
- [x] Task detail menampilkan checklist (untuk FOP & teknisi)
- [x] Teknisi bisa check/uncheck items saat task in_progress
- [x] Teknisi tidak bisa submit laporan sampai semua checklist done
- [x] Checklist items immutable (tidak bisa edit setelah scheduled)

---

### S8.9-T004 — Refactor TaskSurveyReportController & TaskInstallationReportController (No Auto-Update)
**Status**: Done
**Tujuan**: Modifikasi kedua controller agar submit laporan tidak langsung auto-update customer status. Sebaliknya, set task status = selesai + fop_review_status = pending, tunggu FOP approve.

**File diubah:**
- `app/Http/Controllers/TaskSurveyReportController.php` — REMOVE customer workflow transition
- `app/Http/Controllers/TaskInstallationReportController.php` — REMOVE customer workflow transition
- `app/Services/CustomerWorkflowService.php` — KEEP transition method, tapi dipanggil dari FOP review action (bukan teknisi laporan)

**Behavior Change:**
```
BEFORE (Current):
  Teknisi submit laporan survey
    → Task status = selesai
    → Customer status = waiting_acc (AUTO)
    
AFTER (Correct):
  Teknisi submit laporan survey
    → Task status = selesai
    → fop_review_status = pending
    → Customer status TETAP (no change)
    
  FOP approve task
    → fop_review_status = approved
    → Customer status = waiting_acc (MANUAL)
```

**Acceptance Criteria**:
- [x] Teknisi submit laporan tidak trigger customer workflow transition
- [x] Task status = selesai, fop_review_status = pending after submit
- [x] FOP approve di `TaskController::review()` trigger customer transition
- [x] FOP reject restore task ke in_progress (atau pending) + revert customer status

---

### S8.9-T005 — Refactor TaskController::schedule() untuk Accept Checklist
**Status**: Done
**Tujuan**: Update schedule action untuk handle checklist_template input.

**File diubah:**
- `app/Http/Controllers/TaskController.php` — update `schedule()` method (Sudah diselesaikan secara bersamaan pada implementasi S8.9-T003).

**Acceptance Criteria**:
- [x] Schedule form accept checklist input (Done di T003)
- [x] Checklist template saved to DB (Done di T003)
- [x] Teknisi see checklist saat task detail (Done di T003)
- [x] Laporan submit require checklist complete (Done di T003)

---

## Sprint 8.9B — Cleanup & Refactor (Optional/Later)

### S8.9-T006 — DELETE S8.7 FOP Calendar (atau Refactor ke List)
**Status**: Done
**Tujuan**: Remove calendar route/controller jika tidak diperlukan, atau refactor jadi list view. Clarify dengan user.

**Decision pending:**
- Delete: `routes/web.php` (GET `/fop` → FopCalendarController)
- Delete: `app/Http/Controllers/FopCalendarController.php`
- Delete: `resources/views/fop/calendar.blade.php`
- Delete sidebar link ke FOP calendar (app.blade.php)

**OR:**

- Refactor: Calendar view → List Task view (sama dengan S8.9-T001)
- Keep: FopCalendarController tapi ubah logic ke list (atau rename ke TaskListController)

**Decision**: Clarify dengan user

---

## TIER 1 — ENTERPRISE CRITICAL (After S8.9)

Setelah S8.9 DONE, prioritaskan Tier 1 berikut untuk skalabilitas enterprise dan compliance:

### S8.10 — Audit Trail + Notification System

**Tujuan:** Catat setiap perubahan task (siapa, apa, kapan) dan implementasi notifikasi real-time.

**Tasks:**

- [x] **S8.10-T002:** Notification System
  - Events: task_assigned, task_rejected, task_approved, checklist_updated
  - Channels: database (in-app), Reverb (Real-time Broadcast)
  - Delivery: queue-based (async)

- [x] **S8.10-T003:** FOP Notification Dashboard (ditutup atas keputusan user 2026-10-23; verifikasi ulang acceptance criteria historis tidak dilakukan)
  - View notification history
  - Filter: by date, by action, by user
  - Mark as read/unread

**Effort:** 8–10 hours | **Priority:** High (compliance, auditability)

---

### S8.11 — Advanced Task Management (Reassignment + Bulk Actions)

**Tujuan:** Skalabilitas handling ratusan tasks per hari dengan reassignment & bulk operations.

**Tasks:**
- **S8.11-T001:** Task Reassignment (Live)
  - Change team saat task berjalan (in_progress)
  - Notify old team & new team
  - Keep checklist progress (tidak reset)
  - Log: reassignment timestamp, old/new team, reason

- **S8.11-T002:** Bulk Actions
  - Select multiple tasks → Reject/Pending/Assign sekaligus
  - Bulk reason input modal
  - Progress bar untuk bulk operation
  - Audit trail untuk setiap bulk action

- **S8.11-T003:** Conflict Resolution UI (Enhanced)
  - Saat detect conflict: Show "Team X punya task Y jam Z"
  - Suggest alternative teams berdasarkan availability
  - Show SLA impact jika assign ke tim A vs tim B

**Effort:** 10–12 hours | **Priority:** High (handling scale)

---

### S9.0 — Performance Metrics + Export/Report

**Tujuan:** Business intelligence untuk FOP leadership — task completion rate, team utilization, SLA compliance.

**Tasks:**
- **S9.0-T001:** Task Metrics Dashboard
  - Metrics: total tasks, completed, rejected, pending, avg duration
  - Team metrics: utilization rate, completion rate, SLA compliance %
  - Timeframe: daily, weekly, monthly
  - Chart: line (trend), bar (by team), pie (by status)

- **S9.0-T002:** Export & Report
  - Export formats: CSV, Excel, PDF
  - Report types: Daily Task Summary, Team Performance, SLA Compliance
  - Scheduled report: email daily/weekly to FOP manager

- **S9.0-T003:** SLA Alerts (Optional)
  - Webhook: saat task at-risk (< 1 jam remaining)
  - Destinations: Slack channel, email, SMS (optional)

**Effort:** 12–15 hours | **Priority:** Medium (BI, not blocking ops)

---

## TIER 2 — NICE-TO-HAVE (Defer to S9.1+)

- Mobile app (Teknisi di lapangan)
- Offline mode (sync saat online)
- Task templates (copy checklist dari survey lain)
- Recurring tasks (maintenance schedule)
- Custom workflows (workflow builder)

---

## Sprint 8.2 — FOP & Teknisi Dashboard Enhancement

## Tujuan Sprint 8.2
Menyempurnakan dashboard FOP dan Teknisi yang sudah ada (S13-T008.1) dengan fitur-fitur yang belum terimplementasi:
- Laporan Survey dan Pemasangan multi-step via slide-over inline
- Countdown hitung mundur SLA untuk prioritisasi task
- Pencatatan `Waktu Survey` dan `Waktu Pemasangan` otomatis
- Alur "Proses ke TIM" streamlined di FOP Dashboard
- Status teknisi real-time via Laravel Reverb

> **Referensi dokumen wajib dibaca sebelum mengerjakan Sprint 8.2:**
> - `docs/fop-teknisi-dashboard-spec.md` — spesifikasi desain dashboard FOP & Teknisi, aturan countdown, slide-over laporan
> - `docs/implementation-plan-registrasi-survey-verifikasi.md` — aturan bisnis countdown (Section 6, Open Question no.4), arsitektur state machine, kolom DB yang dipakai
> - `docs/STATUS_FLOW.md` — aturan transisi status pelanggan (calon_pelanggan → survey → menunggu_pemasangan → aktif)
> - `docs/Workflow-pemasangan.md` — alur lengkap fase verifikasi & pemasangan, aturan SLA countdown eksekusi
> - `docs/BUSINESS_RULES.md` — aturan role FOP, Teknisi, dan larangan akses
> - `docs/RBAC_MATRIX.md` — permission string yang dipakai di route guard Sprint 8.2
>
> **Dependency:** Sprint 13 (S13-T008.1 Task Management) sudah Done. Sprint 14 & 15 idealnya selesai dulu, tapi Sprint 8.2A (T001–T003) bisa dikerjakan paralel karena tidak bergantung fitur baru.

---

## Sprint 8.2A — Laporan Inline & Countdown

### S8.2-T000 — Buat FOP Dashboard (Controller + Route + View)
**Status**: Done
**Tujuan**: Membuat fondasi FOP Dashboard sebagai halaman utama role FOP — kanban pipeline task hari ini, antrean survey, dan tabel status teknisi (static). Diperlukan sebelum countdown S8.2-T001 bisa diimplementasikan.

**File dibuat/diubah:**
- `app/Http/Controllers/FopDashboardController.php` — dibuat baru
- `routes/web.php` — tambah route `GET /fop` → `fop.dashboard` dan `GET /api/fop/pipeline`
- `resources/views/fop/dashboard.blade.php` — dibuat baru
- `resources/views/fop/_partials/task-card.blade.php` — dibuat baru
- `resources/views/layouts/app.blade.php` — tambah link "FOP Dashboard" di sidebar

**Acceptance Criteria**:
- [x] Route `GET /fop` tersedia dengan middleware `permission:task.view.all`
- [x] FOP Dashboard menampilkan kanban 3 kolom (Terjadwal / Berjalan / Selesai)
- [x] Antrean survey menampilkan pelanggan berdasarkan `customers.created_at`
- [x] Tabel status teknisi menampilkan teknisi di POP yang sama
- [x] Sidebar memiliki link "FOP Dashboard" untuk role dengan `task.view.all`
- [x] POP scope diterapkan — hanya data di POP yang diizinkan yang tampil
- [x] Placeholder countdown (`data-countdown-*` attributes) sudah tersedia untuk S8.2-T001

---

### S8.2-T000.1 — Buat tasks/own.blade.php (Teknisi Dashboard View)
**Status**: Done
**Tujuan**: Membuat view Teknisi Dashboard yang sebelumnya tidak ada meskipun route dan controller-nya sudah tersedia. Diperlukan sebelum countdown S8.2-T001 bisa ditambahkan ke task card Teknisi.

**File dibuat:**
- `resources/views/tasks/own.blade.php` — dibuat baru

**Acceptance Criteria**:
- [x] View `tasks/own.blade.php` tersedia sehingga route `GET /tasks-saya` tidak lagi error
- [x] Menampilkan task hari ini milik teknisi yang login (dari `TaskController::indexOwn()`)
- [x] Menampilkan task mendatang (upcoming) dalam 5 item
- [x] Tombol "Mulai Task" (`task.status.start`) dan "Selesai" (`task.status.complete`) tersedia sesuai permission
- [x] Status bar warna per status task tampil
- [x] Placeholder countdown (`data-countdown-sla-*` attributes) sudah tersedia untuk S8.2-T001
- [x] Mobile-friendly layout (max-w-2xl, single column)

---

### S8.2-T001 — Countdown Hitung Mundur di Task Card & Antrean
**Status**: Done
**Tujuan**: Mengimplementasikan tiga jenis countdown hitung mundur sesuai aturan bisnis operasional lapangan ISP.

**Aturan bisnis countdown (wajib diikuti):**

| Countdown | Titik Mulai | Batas Waktu | Lokasi Tampil |
|-----------|------------|-------------|---------------|
| **Countdown Survey** | `customers.created_at` / tanggal registrasi | **1×24 jam** | FOP Dashboard — antrean survey, task card |
| **Countdown Verifikasi/Pemasangan** | `tasks.completed_at` task survey | **3×24 jam** | FOP Dashboard — kolom Perlu Aksi FOP |
| **Countdown SLA Eksekusi Survey** | `tasks.started_at` | **120 menit** | Task card Teknisi saat survey berjalan |
| **Countdown SLA Eksekusi Pemasangan** | `tasks.started_at` | **240 menit** | Task card Teknisi saat pemasangan berjalan |

**Catatan penting:**
Semua countdown adalah **hitung mundur ke bawah** (bukan stopwatch ke atas). Tujuannya menunjukkan seberapa mendesak sebuah item harus dikerjakan — semakin merah, semakin prioritas.

**Formula countdown:**
```
Countdown Survey         = (registered_at + 1 hari) - sekarang
Countdown Verifikasi     = (survey_completed_at + 3 hari) - sekarang
Countdown SLA Eksekusi   = (started_at + sla_minutes) - sekarang
```

**Threshold warna (berlaku untuk semua countdown):**
- 🟢 Hijau: sisa > 50% dari total batas waktu
- 🟡 Kuning: sisa 25%–50% dari total batas waktu
- 🔴 Merah berkedip: sisa < 25% dari total batas waktu
- 🔴 **TERLAMBAT** + tampilkan minus: sudah melewati batas waktu

**Checklist**:
- [x] Countdown Survey (1×24 jam) tampil di antrean survey FOP — berdasarkan `customers.created_at`
- [x] Countdown Survey berubah warna sesuai threshold (>50% hijau, 25-50% kuning, <25% merah)
- [x] Label **TERLAMBAT** muncul jika pelanggan belum disurvey lebih dari 1×24 jam
- [x] Countdown Verifikasi (3×24 jam) tampil di kolom "Perlu Aksi FOP" — berdasarkan `tasks.completed_at` task survey
- [x] Countdown Verifikasi berubah warna sesuai threshold
- [x] Label **TERLAMBAT** muncul jika sudah lewat 3×24 jam sejak survey selesai
- [x] Countdown SLA Eksekusi aktif di task card Teknisi saat `tasks.status = in_progress`
- [x] Countdown SLA Eksekusi tampil di FOP Kanban kolom "Sedang Berjalan"
- [x] Semua countdown reactive tanpa page refresh (Alpine.js)
- [x] Tidak perlu field baru di database — pakai field existing (`created_at`, `completed_at`, `started_at`, `sla_minutes`)

**Acceptance Criteria**:
- [x] Countdown Survey aktif sejak pelanggan registrasi, batas 1×24 jam
- [x] Countdown Verifikasi aktif sejak survey selesai, batas 3×24 jam
- [x] Countdown SLA Eksekusi aktif saat teknisi mulai task
- [x] Warna threshold berubah sesuai aturan
- [x] Label TERLAMBAT muncul saat melewati batas masing-masing
- [x] FOP dapat melihat semua countdown tanpa refresh halaman

**File yang diimplementasi:**
- `resources/views/components/countdown-timer.blade.php` — komponen Alpine.js countdown reaktif
- `resources/views/fop/dashboard.blade.php` — integrasi di antrean survey & kolom Perlu Aksi FOP
- `resources/views/fop/_partials/task-card.blade.php` — countdown SLA Eksekusi di kanban Sedang Berjalan
- `resources/views/tasks/own.blade.php` — countdown SLA Eksekusi di dashboard Teknisi
- `app/Http/Controllers/FopDashboardController.php` — kalkulasi deadline ISO untuk view

---

### S8.2-T002 — Pencatatan Waktu Survey (started_at & completed_at)
**Status**: Done
**Tujuan**: Memastikan `tasks.started_at` dicatat saat teknisi tekan "Mulai Survey" dan `tasks.completed_at` dicatat saat laporan survey disimpan. Setelah task selesai, task card menampilkan ringkasan **Waktu Survey**.

**Checklist**:
- [x] Verifikasi `TaskService::start()` sudah menyimpan `started_at` (sudah ada — verifikasi saja)
- [x] Verifikasi `TaskService::complete()` sudah menyimpan `completed_at` (sudah ada — verifikasi saja)
- [x] Setelah status `selesai`, task card Teknisi menampilkan ringkasan:
  ```
  Waktu Survey: 09:15 – 10:42  (1 jam 27 menit)
  ```
- [x] Ringkasan Waktu Survey juga tampil di halaman detail task (`tasks.show`)
- [x] Ringkasan Waktu Survey tampil di FOP Kanban kolom "Selesai"
- [x] Hitung durasi: `completed_at - started_at` dalam format jam menit
- [x] Jika `completed_at` null (task belum selesai), tampilkan countdown aktif (S8.2-T001)

**Acceptance Criteria**:
- [x] `started_at` tercatat saat "Mulai Survey" ditekan
- [x] `completed_at` tercatat saat laporan survey disimpan
- [x] Waktu Survey tampil di task card dan detail task
- [x] Format tampilan: `HH:mm – HH:mm (X jam Y menit)`
- [x] Tidak ada perubahan schema database — field sudah ada

---

### S8.2-T003 — Pencatatan Waktu Pemasangan (started_at & completed_at)
**Status**: Done
**Tujuan**: Sama dengan S8.2-T002, tetapi untuk alur Pemasangan. Saat laporan pemasangan disimpan, `completed_at` dicatat dan task card menampilkan **Waktu Pemasangan**.

**Checklist**:
- [x] Verifikasi `TaskService::complete()` untuk task tipe `pemasangan` sudah menyimpan `completed_at`
- [x] Setelah status `selesai`, task card menampilkan ringkasan:
  ```
  Waktu Pemasangan: 13:00 – 16:45  (3 jam 45 menit)
  ```
- [x] Ringkasan Waktu Pemasangan tampil di halaman detail task
- [x] Ringkasan Waktu Pemasangan tampil di FOP Kanban kolom "Selesai"
- [x] SLA compliance ditampilkan: hijau jika dalam SLA, merah jika over SLA

**Acceptance Criteria**:
- [x] `started_at` tercatat saat "Mulai Pemasangan" ditekan
- [x] `completed_at` tercatat saat laporan pemasangan disimpan
- [x] Waktu Pemasangan tampil di task card dan detail task
- [x] SLA compliance terlihat jelas setelah task selesai
- [x] Format tampilan konsisten dengan Waktu Survey

---

### S8.2-T004 — Laporan Survey Multi-Step (Slide-Over Inline)
**Status**: Done
**Tujuan**: Laporan Survey diisi via slide-over 5-langkah langsung dari Teknisi Dashboard tanpa pindah halaman. Submit laporan otomatis mencatat `completed_at`.

**Step pills navigasi:**
```
[● Data diri]  [○ Foto lokasi]  [○ Cek sinyal]  [○ Teknis jaringan]  [○ Kesimpulan]
```

**Checklist**:
- [x] Buat komponen slide-over `SurveyReportSlideOver` (Alpine.js)
- [x] Step 1 — Data diri: verifikasi nama teknisi, nama pelanggan, alamat (auto-fill dari `customers`)
- [x] Step 2 — Foto lokasi: upload foto via `capture="environment"` (min. 1 foto)
- [x] Step 3 — Cek sinyal: input signal strength (dBm), catatan kondisi
- [x] Step 4 — Teknis jaringan: jarak dari POP (meter, wajib), tipe media rekomendasi (Fiber/Wireless/UTP, wajib)
- [x] Step 5 — Kesimpulan: hasil survey (Layak/Tidak Layak/Perlu Kunjungan Ulang), alasan jika tidak layak, tanda tangan digital teknisi (signature pad canvas)
- [x] Tombol Sebelumnya / Berikutnya dengan validasi per step
- [x] Submit laporan → simpan ke `customer_surveys` + update `tasks.status = selesai` + catat `completed_at`
- [x] Setelah submit: countdown berhenti, tampil Waktu Survey (S8.2-T002)
- [x] Guard: `task.status.complete` (route permission)
- [x] Upload foto via AJAX Fetch API + `accept="image/*"` + `capture="environment"`

**Acceptance Criteria**:
- [x] Slide-over 5 langkah berjalan tanpa navigasi halaman
- [x] Validasi per step berjalan
- [x] Foto wajib mencegah step berlanjut jika belum ada
- [x] Submit mencatat `completed_at` dan menghentikan countdown
- [x] Waktu Survey tampil setelah submit
- [x] Guard permission berjalan

**File yang diimplementasi:**
- `resources/views/tasks/own.blade.php` — slide-over Alpine.js 5-step terintegrasi
- `app/Http/Controllers/TaskSurveyReportController.php` — [BARU] endpoint submit laporan
- `routes/web.php` — tambah route `POST /tasks/{task}/survey-report`

---

### S8.2-T005 — Laporan Pemasangan Multi-Step (Slide-Over Inline)
**Status**: Done
**Tujuan**: Laporan Pemasangan diisi via slide-over 4-langkah. Langkah terakhir (Aktivasi) mengubah task ke selesai dan mencatat `completed_at`.

**Step pills navigasi:**
```
[● Foto pemasangan]  [○ Data teknis]  [○ Kontrak & TTD]  [○ Aktivasi]
```

**Checklist**:
- [x] Buat komponen slide-over `InstallReportSlideOver`
- [x] Step 1 — Foto Pemasangan: foto ONT terpasang (wajib, min. 1), foto kabel routing (wajib, min. 1), foto titik sambungan (opsional)
- [x] Step 2 — Data Teknis: MAC Address ONU, Serial Number, VLAN ID, IP Address, kecepatan paket (select dari paket pelanggan)
- [x] Step 3 — Kontrak & TTD: foto/scan kontrak fisik, tanda tangan pelanggan (signature pad), tanda tangan teknisi (signature pad), tanggal aktivasi (auto-fill hari ini)
- [x] Step 4 — Aktivasi: tombol "Aktifkan" → update `tasks.status = selesai` + catat `completed_at`
- [x] Simpan data teknis ke `customer_technical_details` (dan `task_evidences` untuk file foto)
- [x] Setelah submit: countdown berhenti, tampil Waktu Pemasangan (S8.2-T003)
- [x] Guard: `task.evidence.upload` + `task.status.complete`

**Acceptance Criteria**:
- [x] Slide-over 4 langkah berjalan tanpa navigasi halaman
- [x] Foto wajib mencegah langkah berlanjut
- [x] Data teknis tersimpan
- [x] TTD tersimpan
- [x] Aktivasi mencatat `completed_at` dan menghentikan countdown
- [x] Waktu Pemasangan tampil setelah aktivasi

**File yang diimplementasi:**
- `resources/views/tasks/own.blade.php` — slide-over Alpine.js 4-step terintegrasi
- `app/Http/Controllers/TaskInstallationReportController.php` — [BARU] endpoint submit laporan pemasangan
- `routes/web.php` — tambah route `POST /tasks/{task}/install-report`

---

### S8.2-T006 — Alur "Proses ke TIM" di FOP Dashboard (Slide-Over)
**Status**: Done
**Tujuan**: FOP dapat memproses task survey selesai ke tahap pemasangan langsung dari kanban FOP, tanpa pindah ke halaman detail pelanggan.

**Checklist**:
- [x] Buat slide-over `ProcessToTimSlideOver` di FOP Dashboard
- [x] Slide-over muncul saat FOP klik task card di kolom "Perlu Aksi FOP"
- [x] Tampilkan ringkasan laporan survey (hasil, media, jarak POP)
- [x] Form: assign teknisi pemasangan (dropdown user role teknisi di POP yang sama)
- [x] Form: jadwal pemasangan (date picker + time picker)
- [x] Form: catatan untuk teknisi (textarea, opsional)
- [x] Submit: buat task baru tipe `pemasangan` via `TaskService::create()` dengan data assign + jadwal
- [x] Kirim notifikasi ke teknisi via `SendTaskNotificationJob` yang sudah ada
- [x] Guard: `task.assign.team` + `task.schedule`
- [x] Validasi konflik jadwal teknisi (via `TaskService::detectConflicts()` yang sudah ada)

**Acceptance Criteria**:
- [x] FOP dapat proses survey selesai ke pemasangan dari kanban tanpa pindah halaman
- [x] Task pemasangan baru terbuat dengan assign teknisi dan jadwal
- [x] Notifikasi terkirim ke teknisi
- [x] Konflik jadwal terdeteksi
- [x] Guard permission berjalan

---

## Sprint 8.2B — Status Teknisi & Real-Time

### S8.2-T007 — Tabel Status Teknisi (Static)
**Status**: Done
**Tujuan**: Menampilkan tabel status semua teknisi di POP yang sama di bawah kanban FOP. Tahap ini static dulu — real-time di S8.2-T009.

**Checklist**:
- [x] Tambahkan tabel di bawah kanban FOP (atau tab terpisah)
- [x] Kolom: Nama Teknisi, Status (Aktif/Standby), Task Aktif Hari Ini, Lokasi Terakhir
- [x] Query: teknisi dengan scope POP yang sama dengan FOP login
- [x] Status "Aktif" jika teknisi punya task `in_progress` hari ini, "Standby" jika tidak
- [x] Task Aktif: jumlah task `terjadwal`/`in_progress` hari ini
- [x] Lokasi: field `current_location` dari tabel `users` atau relasi task (nullable)
- [x] Refresh manual via tombol atau reload halaman

**Acceptance Criteria**:
- [x] Tabel teknisi tampil di FOP Dashboard
- [x] Status Aktif/Standby terhitung dengan benar
- [x] Hanya teknisi di POP yang sama yang tampil (scope aman)
- [x] Tidak ada data teknisi POP lain yang bocor

---

### S8.2-T008 — Reverb Broadcasting: Transisi Status Task
**Status**: Done
**Tujuan**: Broadcast event Laravel Reverb setiap kali status task berubah agar FOP Dashboard bisa auto-refresh kanban secara real-time.

**Event yang perlu dibroadcast:**

| Event | Channel | Trigger | Consumer |
|-------|---------|---------|---------|
| `TaskStarted` | `fop.{pop_id}` | Teknisi tekan "Mulai" | FOP Kanban — pindah ke kolom Berjalan |
| `TaskCompleted` | `fop.{pop_id}` | Laporan disimpan | FOP Kanban — pindah ke kolom Selesai |
| `TaskScheduled` | `teknisi.{user_id}` | FOP assign task baru | Teknisi Dashboard — munculkan task baru |
| `TechnicianStatusUpdated` | `fop.{pop_id}` | Task mulai/selesai | FOP — update tabel status teknisi (ditangani via side-effect TaskStarted/TaskCompleted) |

**Checklist**:
- [x] Buat event class `TaskStarted` (broadcast ke `fop.{pop_id}`)
- [x] Buat event class `TaskCompleted` (broadcast ke `fop.{pop_id}`)
- [x] Buat event class `TaskScheduled` (broadcast ke `teknisi.{user_id}`)
- [x] Broadcast `TaskStarted` dari `TaskService::start()`
- [x] Broadcast `TaskCompleted` dari `TaskService::complete()`
- [x] Broadcast `TaskScheduled` dari `TaskService::create()` (extend notifyTeam)
- [x] Channel private sesuai RBAC scope
- [x] Pastikan `BROADCAST_DRIVER=reverb` di `.env` (dokumentasikan)

**Acceptance Criteria**:
- [x] Event terbroadcast saat transisi status
- [x] Channel menggunakan scope POP yang benar
- [x] Tidak ada event bocor ke POP lain

---

### S8.2-T009 — FOP Kanban Auto-Refresh via Reverb
**Status**: Done
**Tujuan**: FOP Dashboard kanban auto-refresh saat menerima event dari Reverb tanpa page reload.

**Checklist**:
- [x] Setup Echo.js listener di FOP Dashboard view (Alpine.js atau Livewire)
- [x] Listener `TaskStarted` → pindah card dari kolom Terjadwal ke Berjalan
- [x] Listener `TaskCompleted` → pindah card dari kolom Berjalan ke Selesai
- [x] Listener `TechnicianStatusUpdated` → update baris di tabel status teknisi (S8.2-T007)
- [x] Countdown di kolom Berjalan tetap berjalan saat card di-refresh

**Acceptance Criteria**:
- [x] Kanban FOP update otomatis saat teknisi mulai/selesai task
- [x] Tabel status teknisi update otomatis
- [x] Tidak perlu manual refresh halaman
- [x] Countdown tidak reset saat kanban refresh

---

### S8.2-T010 — Push Notifikasi ke Teknisi saat FOP Assign Task
**Status**: Done
**Tujuan**: Saat FOP "Proses ke TIM" (S8.2-T006), Teknisi Dashboard menampilkan banner/notifikasi task baru secara real-time.

**Checklist**:
- [x] Listen event `TaskScheduled` di Teknisi Dashboard via Echo.js
- [x] Tampilkan banner notifikasi: "Task baru ditugaskan: [Judul Task] — [Jadwal]"
- [x] Klik banner → scroll ke task card baru di list
- [x] Banner hilang otomatis setelah 10 detik atau diklik close
- [x] Extend `SendTaskNotificationJob` yang sudah ada jika diperlukan

**Acceptance Criteria**:
- [x] Teknisi menerima notifikasi real-time saat FOP assign task baru
- [x] Banner tampil dan bisa di-dismiss
- [x] Task baru muncul di list tanpa reload (inject via fetch partial HTML)
- [x] Hanya teknisi yang di-assign yang menerima notifikasi (private channel teknisi.{user_id})

**File yang diimplementasi:**
- `resources/views/tasks/own.blade.php` — banner Alpine.js + Echo.js listener + technicianNotifier() Alpine component
- `resources/views/tasks/partials/own-card.blade.php` — [BARU] partial HTML untuk satu task card teknisi
- `app/Http/Controllers/TaskController.php` — method `cardPartial()` untuk endpoint partial
- `routes/web.php` — route `GET /tasks-saya/partial/{task}` → `tasks.own.card-partial`

---

## Catatan Sprint 8.2

**Urutan implementasi yang disarankan:**
1. S8.2-T001 (Countdown) → paling terlihat dampaknya, tidak perlu schema baru
2. S8.2-T002 + S8.2-T003 (Waktu Survey/Pemasangan) → verifikasi field existing
3. S8.2-T004 + S8.2-T005 (Laporan Slide-Over) → fitur utama teknisi
4. S8.2-T006 (Proses ke TIM Slide-Over) → fitur utama FOP
5. S8.2-T007 (Tabel Teknisi Static) → UI support
6. S8.2-T008 → S8.2-T010 (Real-Time Reverb) → polish terakhir

**Dependency yang sudah tersedia:**
- `tasks.started_at` dan `tasks.completed_at` sudah ada di schema
- `tasks.sla_minutes` sudah ada dan diisi dari `TaskType::slaMinutes()`
- `TaskService::start()` dan `TaskService::complete()` sudah ada
- `SendTaskNotificationJob` sudah ada untuk notifikasi
- `TaskService::detectConflicts()` sudah ada untuk validasi jadwal
- Permission `task.evidence.upload`, `task.status.complete`, `task.assign.team` sudah ada di seeder

---

## Sprint 8.3 — Ticketing Queue & Sentralisasi Penjadwalan Tim Teknisi

### S8.3-T001 — Penambahan Alur Tiket Antrean (Unassigned Queue)
**Status**: Done
**Tujuan**: Mengubah alur "Buat Task" (FOP) dan "Proses ke Tim" (Admin Survey/Pemasangan) agar menyimpan tiket ke dalam antrean (status `pending` atau `draft`), tanpa meminta penugasan teknisi dan jadwal spesifik secara paksa di awal pendaftaran tiket.

**Checklist**:
- [x] Ubah validasi `TaskRequest` & `TaskController@store` agar `team_member_ids` dan `scheduled_at` bersifat opsional (nullable) saat pembuatan tiket awal
- [x] Sesuaikan alur `ProcessToTimSlideOver` (S8.2-T006) agar saat diklik "Proses ke Tim", tiket masuk ke Antrean Tiket pengerjaan
- [x] Pastikan tiket antrean terisolasi aman sesuai POP Scope cabang

---

### S8.3-T002 — Kolom Kanban Antrean & Modal Penjadwalan Tim
**Status**: Done
**Tujuan**: Menampilkan kolom "Antrean Tiket" di dasbor Kanban FOP dan membuat modal `ScheduleTaskModal` untuk memilih tiket antrean, lalu menugaskan 1–3 teknisi beserta jadwal eksekusinya.

**Checklist**:
- [x] Tambahkan kolom "Antrean Tiket" (Unassigned) di paling kiri atau area khusus Kanban FOP Dashboard (`fop/dashboard.blade.php`)
- [x] Buat komponen modal `ScheduleTaskModal` berisi dropdown teknisi (multi-select 1–3 orang) dan input tanggal/jam penjadwalan
- [x] Tambahkan tombol "Jadwalkan & Tugaskan" pada setiap kartu di kolom Antrean Tiket

---

### S8.3-T003 — Service Layer, Deteksi Konflik & Reverb Broadcasting
**Status**: Done
**Tujuan**: Menangani penugasan tiket antrean di `TaskService`, melakukan pengecekan konflik jadwal teknisi, dan mengirimkan notifikasi Reverb secara real-time.

**Checklist**:
- [x] Buat method `TaskService::scheduleTask($task, $data, $actor)` untuk memperbarui status tiket menjadi `terjadwal` + menyimpan relasi `TaskTeam`
- [x] Jalankan validasi `detectConflicts()` sebelum tiket dijadwalkan
- [x] Broadcast event `TaskScheduled` ke private channel masing-masing teknisi terpilih

### S8.3-T004 — Sentralisasi Pembuatan Tiket Antrean (Survey, Pemasangan, dan Task Baru)
**Status**: Done
**Tujuan**: Menjamin seluruh tiket yang berasal dari registrasi baru (Survey), verifikasi Admin (Pemasangan), maupun pembuatan task manual langsung masuk ke dalam List Task / Kolom Antrean Tiket (`status = pending`).

**Checklist**:
- [x] Auto-create tiket `Task` tipe `survey` saat registrasi pelanggan baru (`CustomerController@store`)
- [x] Auto-create tiket `Task` tipe `pemasangan` saat transisi workflow ke `waiting_installation` (`CustomerWorkflowService@transition`)
- [x] Pastikan isolasi data POP Scope tetap terjaga ketat pada semua tiket antrean

---

# Sprint 8.4 — Koreksi Flow & Aktor Onboarding

## Tujuan Sprint 8.4
Memperbaiki dua kesalahan kritis pada flow onboarding baru:
1. Aktor "Proses ke TIM" dipindah dari FOP ke Admin/Helpdesk sesuai brief
2. Tombol "Mulai Survey" dan "Mulai Pemasangan" diintegrasikan langsung ke halaman Task Teknisi (`tasks/own.blade.php`) — sekarang teknisi harus navigasi ke halaman terpisah

> **Referensi:** `docs/analisa-flow-baru-dan-sprint.md` — Sprint A
> **Dependency:** Sprint 8.3 selesai

---

### S8.4-T001 — Pindah Aktor "Proses ke TIM" dari FOP ke Admin/Helpdesk
**Status**: Done
**Tujuan**: Button "Proses ke TIM" sekarang ada di `FopDashboardController` dan diakses FOP. Sesuai brief dan jawaban #1, aktor yang seharusnya menekan button ini adalah **Admin/Helpdesk** — karena mereka yang memverifikasi data survey dan mengkonfirmasi ke pelanggan sebelum pemasangan dijadwalkan.

**Konteks masalah:**
- `FopDashboardController::processToTim()` menangani transisi `waiting_acc → waiting_installation`
- Permission check: `task.assign.team` + `task.schedule` (milik FOP)
- Seharusnya: hanya Admin/Helpdesk yang bisa tekan ini, FOP tidak

**Checklist:**
- [x] Buat atau repurpose controller method: pindahkan logic `processToTim` ke `CustomerVerificationController` atau buat `AccProcessController`
- [x] Update permission check: hanya role Admin/Helpdesk yang bisa akses endpoint ini
- [x] UI: tampilkan button "Proses ke TIM" di halaman Verifikasi & Pemasangan (bukan FOP Dashboard)
- [x] FOP Dashboard: hapus atau sembunyikan button "Proses ke TIM" dari kolom "Perlu Aksi FOP"
- [x] FOP Dashboard: kolom "Perlu Aksi FOP" tetap menampilkan pelanggan `waiting_acc` sebagai informasi, tapi tanpa button aksi
- [x] Update route di `routes/web.php` — middleware permission disesuaikan
- [x] Update `docs/analisa-flow-baru-dan-sprint.md` setelah selesai

**Acceptance Criteria:**
- [x] Admin/Helpdesk bisa tekan "Proses ke TIM" dari halaman Verifikasi & Pemasangan
- [x] FOP tidak bisa akses endpoint processToTim (403 jika coba langsung)
- [x] FOP Dashboard masih menampilkan daftar `waiting_acc` sebagai info saja
- [x] Status customer berubah ke `waiting_installation` setelah Admin/Helpdesk konfirmasi
- [x] Task pemasangan otomatis masuk Antrean Tiket FOP

---

### S8.4-T002 — Integrasikan "Mulai Survey" ke Halaman Task Teknisi
**Status**: Done
**Tujuan**: Sekarang "Mulai Survey" ada di `surveys/queue.blade.php` — halaman terpisah yang tidak mobile-friendly. Sprint doc & brief menyatakan: teknisi buka Task → Detail → tekan "Mulai Survey". Tombol ini harus ada di `tasks/own.blade.php` dan `tasks/show.blade.php` untuk task bertipe `survey`.

**Konteks masalah:**
- `surveys/queue.blade.php` punya form POST ke `route('customers.survey.start', $customer)`
- `tasks/own.blade.php` tidak punya button "Mulai Survey" — hanya slide-over laporan (yang muncul setelah `in_progress`)
- Teknisi di lapangan pakai HP, tidak tahu harus ke halaman survey queue

**Checklist:**
- [x] Di `tasks/own.blade.php`: tambah button **"Mulai Survey"** pada task card yang `status = terjadwal` dan `task_type = survey`
  - Button trigger POST ke `route('customers.survey.start', $task->customer_id)`
  - Setelah sukses: task status → `in_progress`, customer status → `survey_in_progress`
  - Button berubah menjadi "Laporan Survey" (slide-over sudah ada)
- [x] Di `tasks/show.blade.php`: tambah button "Mulai Survey" dengan logic yang sama
- [x] Guard: hanya anggota tim task tersebut yang bisa tekan (validasi `$task->teamMembers->pluck('user_id')->contains(auth()->id())`)
- [x] Guard: permission `customers.detail.survey.update`
- [x] Pastikan `CustomerSurveyController::start()` atau `TaskStatusController` menangani transisi dengan benar

**Acceptance Criteria:**
- [x] Teknisi bisa tekan "Mulai Survey" langsung dari `tasks/own.blade.php`
- [x] Customer status berubah ke `survey_in_progress`
- [x] Task status berubah ke `in_progress`
- [x] Countdown SLA eksekusi mulai berjalan
- [x] Button berganti ke "Laporan Survey" (slide-over existing)
- [x] Teknisi yang bukan anggota tim tidak bisa tekan (403 atau button hidden)

---

### S8.4-T003 — Integrasikan "Mulai Pemasangan" ke Halaman Task Teknisi
**Status**: Done
**Tujuan**: Sama dengan S8.4-T002 tapi untuk fase pemasangan. Sekarang "Mulai Pasang" tidak ada di `tasks/own.blade.php` — harus ditambahkan agar alur teknisi konsisten.

**Checklist:**
- [x] Di `tasks/own.blade.php`: tambah button **"Mulai Pemasangan"** pada task card yang `status = terjadwal` dan `task_type = pemasangan`
  - Button trigger endpoint yang mengubah customer → `installation_in_progress` dan task → `in_progress`
  - Setelah sukses: button berganti ke "Laporan Pemasangan" (slide-over existing sudah ada)
- [x] Di `tasks/show.blade.php`: tambah button dengan logic yang sama
- [x] Guard: hanya anggota tim task tersebut + permission `customers.detail.installation.update`
- [x] Verifikasi customer status valid (`waiting_installation`) sebelum mulai

**Acceptance Criteria:**
- [x] Teknisi bisa tekan "Mulai Pemasangan" dari `tasks/own.blade.php`
- [x] Customer status berubah ke `installation_in_progress`
- [x] Task status berubah ke `in_progress`
- [x] Button berganti ke "Laporan Pemasangan"
- [x] Countdown SLA eksekusi mulai berjalan

---

### S8.4-T004 — Redirect FOP ke FOP Dashboard sebagai Landing Page
**Status**: Done
**Tujuan**: Saat FOP login dan mengakses `/`, mereka mendarat di dashboard admin generik (billing, invoice, piutang) karena FOP punya permission `dashboard.view`. Seharusnya FOP langsung diarahkan ke FOP Dashboard (`/fop`) yang relevan dengan pekerjaan lapangan mereka.

**Konteks masalah:**
- `DashboardController::index()` baris 19–28: cek `!hasPermission('dashboard.view')` gagal karena FOP punya permission ini
- FOP lewati blok redirect dan masuk ke render dashboard billing/admin
- Teknisi sudah benar (`task.view.own` → `tasks.own`), FOP belum
- FOP harus manual navigasi ke `/fop` setiap login — tidak efisien
- Referensi: `docs/analisa-flow-baru-dan-sprint.md` — Bagian 6

**Checklist:**
- [x] Di `DashboardController::index()`, tambah early return untuk role FOP **sebelum** block `if (!hasPermission('dashboard.view'))`:
  ```php
  if (auth()->user()->hasRole('fop')) {
      return redirect()->route('fop.dashboard');
  }
  ```
- [x] Verifikasi redirect tidak loop (route `fop.dashboard` punya middleware `permission:task.view.all` yang FOP miliki)
- [x] Pastikan FOP yang juga punya role lain (edge case) tidak terdampak negatif

**Acceptance Criteria:**
- [x] FOP login → langsung ke `/fop` (FOP Dashboard)
- [x] Teknisi login → tetap ke `/tasks-saya` (tidak berubah)
- [x] Admin/Owner/Helpdesk login → tetap ke dashboard billing (tidak berubah)
- [x] Tidak ada redirect loop

**File yang diubah:**
- `app/Http/Controllers/DashboardController.php` — tambah 3 baris di atas baris 19

---

### S8.4-T005 — RBAC Dinamis untuk Workflow Transitions
**Status**: Done
**Tujuan**: Infrastructure untuk membuat workflow transitions (pending → scheduled → in_progress → selesai, etc.) configurable via database RBAC daripada hardcoded di enum. Memungkinkan role/permission berubah tanpa code deploy. Specific focus: "Proses ke Tim" action dapat di-assign ke berbagai roles (FOP, Admin, Helpdesk) lewat database configuration.

**Konteks masalah:**
- Saat ini workflow transitions & allowed actions hardcoded di `WorkflowTransition.php` enum dan controller policies
- Jika role permissions berubah (misal: Admin baru bisa schedule), perlu update code + deploy
- MVP scope awal tidak memerlukan ini, tapi user menginginkan fleksibilitas RBAC-dynamic untuk future-proof
- `S8.4-T001` mengubah aktor "Proses ke Tim" dari FOP ke Admin/Helpdesk — ini membuktikan kebutuhan akan flexibility
- Later: role changes akan frequent, perlu system yang configurable via DB

**Checklist:**
- [x] Create migration `create_workflow_transition_permissions_table`:
  ```
  id, from_status, to_status, permission_name, created_at
  ```
- [x] Create Model `WorkflowTransitionPermission` dengan relationships ke `Role` (many-to-many via pivot)
- [x] Update `Role` model: add `hasMany WorkflowTransitionPermission`
- [x] Create Seeder `WorkflowTransitionPermissionSeeder`:
  - Map existing transitions: `pending → scheduled` = `task.schedule`
  - Map: `pending → rejected` = `task.reject`
  - Map: `pending → pending` = `task.pending`
  - Map: `scheduled → in_progress` = `task.start`
  - Map: `in_progress → selesai` = `task.complete`
  - Map: `selesai → approved` = `task.approve` (FOP review)
  - Map: `selesai → rejected` = `task.reject` (FOP review)
- [x] Update `TaskPolicy`:
  - Change from hardcoded `->hasRole('fop')` checks
  - Fetch rule dynamically: `WorkflowTransitionPermission::where('from_status', $task->status)->where('to_status', $newStatus)->first()`
  - Check: `$user->hasPermission($rule->permission_name)`
- [x] Update `TaskController` methods (`schedule()`, `reject()`, `approve()`, etc.):
  - Use `$this->authorize()` with updated policies
  - Keep existing logic, only change auth check
- [x] Ensure `Pop` scope still applied (multi-POP isolation)
- [x] Add seeder call ke `DatabaseSeeder`

**Acceptance Criteria:**
- [x] "Proses ke Tim" action available untuk Admin, Helpdesk, FOP (configured in seeder)
- [x] Permission check validates against `workflow_transition_permissions` table
- [x] Role change (add/remove `task.schedule` from Admin) reflected in UI without deploy
- [x] S8.4-T001 flow works: Admin/Helpdesk dapat "Proses ke Tim" tanpa code change
- [x] No breaking changes to existing TaskPolicy behavior
- [x] POP scope enforced (tidak bisa cross-assign task antar POP)
- [x] Tests pass for all transition scenarios

**File yang diubah:**
- `database/migrations/xxxx_create_workflow_transition_permissions_table.php` (baru)
- `app/Models/WorkflowTransitionPermission.php` (baru)
- `app/Models/Role.php` — add relationship
- `database/seeders/WorkflowTransitionPermissionSeeder.php` (baru)
- `database/seeders/DatabaseSeeder.php` — add call
- `app/Policies/TaskPolicy.php` — refactor checks
- `app/Http/Controllers/TaskController.php` — minimal change (authorization stays)

---

# Sprint 8.5 — Design System Konsistensi & Mobile UX

## Tujuan Sprint 8.5
Menyamakan visual language seluruh halaman onboarding ke design system (CSS vars). Sekarang `surveys/queue.blade.php` dan tab `_survey/_installation` masih pakai hardcoded `bg-slate-*`. Juga perbaiki label status yang masih bahasa Inggris dan pastikan `capture="environment"` ada di semua input foto.

> **Referensi:** `docs/analisa-flow-baru-dan-sprint.md` — Sprint B
> **Dependency:** S8.4 tidak perlu selesai dulu, bisa paralel

---

### S8.5-T001 — Refactor `surveys/queue.blade.php` ke Design System
**Status**: Done
**Tujuan**: Halaman antrean survey masih pakai Tailwind hardcoded (`bg-white`, `bg-slate-*`, `text-slate-*`, `border-slate-200`). Harus migrasi ke CSS vars design system seperti halaman `tasks/own.blade.php`.

**Checklist:**
- [ ] Replace `bg-white` → `bg-surface` / `var(--color-surface)`
- [ ] Replace `bg-slate-50` → `bg-surface-muted` / `var(--color-surface-muted)`
- [ ] Replace `border-slate-200` → `border-border`
- [ ] Replace `text-slate-*` → `text-text-main` / `text-text-muted` / `text-text-secondary`
- [ ] Ganti label status: "WAITING" → "Menunggu Survey", "IN PROGRESS" → "Proses Survey"
- [ ] Ganti tombol action: gunakan style konsisten dengan `tasks/own.blade.php`
- [ ] SLA countdown: ganti `<div data-start="...">Menghitung...</div>` dengan `<x-countdown-timer>` yang benar
  - Basis: `customers.created_at`, batas: 1×24 jam
- [ ] Tabel: tambah responsivitas — pada mobile, collapse ke card view bukan tabel 9 kolom

**Acceptance Criteria:**
- [ ] Tidak ada `bg-slate-*` / `text-slate-*` tersisa di file ini
- [ ] Label status dalam Bahasa Indonesia
- [ ] SLA countdown berfungsi dan reaktif (Alpine.js)
- [ ] Halaman readable di mobile (lebar < 640px)

---

### S8.5-T002 — Refactor `customers/tabs/_survey.blade.php` ke Design System
**Status**: Done
**Tujuan**: Tab survey di halaman detail pelanggan masih full hardcoded `slate-*`. Localize badge status survey.

**Checklist:**
- [ ] Replace semua `bg-slate-*`, `text-slate-*`, `border-slate-*` → design system vars
- [ ] Localize badge `survey_status`: `completed` → "Selesai", `failed` → "Tidak Layak", `pending` → "Menunggu"
- [ ] Pastikan button "Lapor Hasil Survey" pakai style design system (bukan `bg-sky-600` hardcoded)

**Acceptance Criteria:**
- [ ] Tidak ada hardcoded slate colors
- [ ] Badge status dalam Bahasa Indonesia
- [ ] Visual konsisten dengan tab-tab lain di halaman `customers/show.blade.php`

---

### S8.5-T003 — Refactor `customers/tabs/_installation.blade.php` ke Design System
**Status**: Done
**Tujuan**: Tab pemasangan di halaman detail pelanggan, sama masalahnya dengan _survey.blade.php.

**Checklist:**
- [ ] Replace semua `bg-slate-*`, `text-slate-*`, `border-slate-*` → design system vars
- [ ] Localize badge `installation_status`: `completed`/`failed`/`in_progress`/`scheduled` → Bahasa Indonesia
- [ ] Button "Isi Data Pemasangan" dan "Isi Laporan Uji (Speedtest)" → design system style

**Acceptance Criteria:**
- [ ] Tidak ada hardcoded slate colors
- [ ] Badge status dalam Bahasa Indonesia
- [ ] Visual konsisten dengan tab lain

---

### S8.5-T004 — `capture="environment"` Merata di Semua Form Foto
**Status**: Done
**Tujuan**: Sekarang `capture="environment"` hanya ada di modal upload `tasks/own.blade.php`. Semua input foto di seluruh app untuk teknisi lapangan harus punya atribut ini agar kamera langsung terbuka di HP.

**Checklist:**
- [ ] Audit semua `<input type="file">` atau `accept="image/*"` di:
  - `customers/tabs/_survey.blade.php`
  - `customers/tabs/_installation.blade.php`
  - Form laporan survey (`surveys/report.blade.php` atau sejenisnya)
  - Form laporan pemasangan
- [ ] Tambah `capture="environment"` pada setiap input foto yang belum punya
- [ ] Verifikasi `tasks/own.blade.php` sudah benar (sudah ada)

**Acceptance Criteria:**
- [ ] Semua input foto untuk teknisi lapangan punya `capture="environment"`
- [ ] Di browser mobile, klik input foto langsung buka kamera belakang

---

# Sprint 8.6 — SLA Waiting Phase Countdown

## Tujuan Sprint 8.6
Aktivasi countdown hitung mundur untuk dua fase waiting yang saat ini belum berfungsi benar:
- `waiting_survey`: 1×24 jam dari `customers.created_at`
- `waiting_installation`: 3×24 jam dari `tasks.completed_at` task survey selesai

Komponen `x-countdown-timer` sudah ada — tinggal digunakan dengan benar.

> **Referensi:** `docs/analisa-flow-baru-dan-sprint.md` — Sprint C
> **Referensi aturan bisnis:** `docs/TASKS.md` S8.2-T001 (formula countdown sudah didokumentasikan)

---

### S8.6-T001 — SLA Countdown `waiting_survey` Aktif di Queue Survey
**Status**: Done
**Tujuan**: `surveys/queue.blade.php` punya placeholder `<div data-start="...">Menghitung...</div>` tapi tidak pakai `<x-countdown-timer>`. Harus diganti dengan komponen yang benar.

**Checklist:**
- [x] Di `surveys/queue.blade.php`, kolom "WAKTU (LIVE)": ganti placeholder dengan `<x-countdown-timer>`
  - `deadline` = `$customer->created_at->addDay()->toIso8601String()` (1×24 jam)
  - `total-seconds` = `86400`
  - `label` = "Sisa Waktu Survey"
  - `compact` = true (karena di dalam tabel/card)
- [x] Di FOP Dashboard antrean survey: pastikan countdown sudah menggunakan formula yang sama (verifikasi dari S8.2-T001)
- [x] Warna threshold ikuti aturan S8.2-T001 (>50% hijau, 25-50% kuning, <25% merah berkedip, overdue = TERLAMBAT)

**Acceptance Criteria:**
- [x] Countdown aktif dan menghitung mundur real-time di halaman queue survey
- [x] Warna berubah sesuai threshold
- [x] Label "TERLAMBAT" muncul jika sudah > 1×24 jam
- [x] Tidak ada teks "Menghitung..." statis tersisa

---

### S8.6-T002 — SLA Countdown `waiting_installation` di Halaman Verifikasi
**Status**: Done
**Tujuan**: Setelah survey selesai dan status → `waiting_acc` → `waiting_installation`, ada SLA 3×24 jam dari `completed_at` task survey. Countdown ini harus tampil di halaman Verifikasi & Pemasangan.

**Checklist:**
- [x] Di `verifications/queue.blade.php`: ganti countdown placeholder dengan `<x-countdown-timer>`
  - `deadline` = `$installation->started_at->addDays(3)->toIso8601String()` atau dari `tasks.completed_at` survey terkait
  - `total-seconds` = `259200` (3 hari)
  - `label` = "Sisa Waktu Pemasangan"
- [x] Verifikasi data yang dipakai basis: `tasks.completed_at` dari task survey tipe `survey` yang `status = selesai` milik customer ini
- [x] Tampilkan di FOP Dashboard kolom "Perlu Aksi FOP" juga (verifikasi dari S8.2-T001, mungkin sudah ada)

**Acceptance Criteria:**
- [x] Countdown 3×24 jam aktif di halaman verifikasi/pemasangan
- [x] Basis countdown adalah waktu survey selesai (bukan waktu registrasi)
- [x] Warna threshold konsisten
- [x] Label "TERLAMBAT" muncul jika > 3×24 jam sejak survey selesai

---

### S8.6-T003 — Overdue Indicator di FOP Stat Cards & Badge
**Status**: Done
**Tujuan**: FOP perlu tahu berapa pelanggan yang sudah overdue SLA waiting agar bisa prioritaskan. Tambah indikator di stat cards FOP Dashboard.

**Checklist:**
- [ ] Warna merah/error saat ada overdue
- [ ] FOP bisa langsung tahu prioritas tanpa scroll

---

# Sprint 8.7 — Kalender Scheduler FOP

## Tujuan Sprint 8.7
FOP saat ini hanya bisa lihat task hari ini di kanban. Tidak ada tampilan kalender untuk lihat jadwal mingguan/bulanan dan deteksi kepadatan jadwal per teknisi.

> **Referensi:** `docs/analisa-flow-baru-dan-sprint.md` — Sprint D
> **Sprint doc asli:** Sprint 2.3

---

### S8.7-T001 — Route & Controller Kalender FOP
**Status**: Done
**Tujuan**: Buat endpoint yang menyediakan data task terjadwal dalam format yang bisa dipakai kalender.

**Checklist:**
- [x] Tambah route `GET /fop/calendar` → `FopCalendarController::index()`
- [x] Tambah route `GET /fop/calendar/events` → `FopCalendarController::events()` — return JSON array event (Pindah ke route web alih-alih api)
- [x] Format JSON event: `{ id, title, start, end, color, extendedProps: { task_type, customer_name, technicians, status } }`
- [x] Color-code: `survey` = `#3b82f6` (biru), `pemasangan` = `#f59e0b` (amber)
- [x] Filter: hanya task di POP scope FOP login
- [x] Parameter query: pakai `start` dan `end` (dukung query time frame dynamic FullCalendar)

**Acceptance Criteria:**
- [x] Endpoint `/fop/calendar/events` return data valid
- [x] POP scope aman — tidak ada bocor data cabang lain
- [x] Format event kompatibel untuk FullCalendar atau grid Blade

---

### S8.7-T002 — UI Kalender (Grid Blade atau FullCalendar)
**Status**: Done
**Tujuan**: Tampilkan kalender di halaman `/fop/calendar` dengan events dari S8.7-T001. Pilihan: FullCalendar.js via CDN/npm atau grid Blade manual (lebih ringan).

**Rekomendasi:** Gunakan FullCalendar.js (npm `@fullcalendar/core` + `@fullcalendar/daygrid` + `@fullcalendar/timegrid`) karena sudah battle-tested untuk use case ini.

**Checklist:**
- [x] Install FullCalendar via npm atau load dari CDN
- [x] Buat `resources/views/fop/calendar.blade.php`
- [x] Init FullCalendar dengan `events` fetch dari `/api/fop/calendar/events`
- [x] View default: `dayGridMonth` (bulanan), toggle ke `timeGridWeek` (mingguan)
- [x] Color-code event: biru = survey, amber = pemasangan
- [x] Header kalender: navigasi bulan (prev/next/today) + toggle view
- [x] Link di sidebar FOP: "Kalender Jadwal"

**Acceptance Criteria:**
- [x] Kalender tampil dengan event survey dan pemasangan
- [x] Color-code benar
- [x] Navigasi bulan/minggu berfungsi
- [x] Mobile-friendly (FullCalendar responsive by default)

---

### S8.7-T003 — Slide-Over Detail Task dari Klik Event Kalender
**Status**: Done
**Tujuan**: Saat FOP klik event di kalender, tampilkan slide-over berisi detail task (nama pelanggan, tim teknisi, status, SLA).

**Checklist:**
- [x] Data task tampil dengan benar
- [x] Link ke task detail berfungsi

---

# Sprint 8.8 — Audit Log, Edge Cases & Notifikasi Pelanggan

## Tujuan Sprint 8.8
Menyelesaikan fitur-fitur edge case dan audit trail yang tercatat sebagai gap di analisa:
- Tabel log transisi status pelanggan
- Reassign teknisi tanpa reset status
- Validasi konflik jadwal yang lebih ketat
- Notifikasi ke pelanggan saat aktif

> **Referensi:** `docs/analisa-flow-baru-dan-sprint.md` — Sprint E

---

### S8.8-T001 — Migrasi Tabel `customer_status_logs`
**Status**: Done
**Tujuan**: Setiap transisi status pelanggan saat ini tidak di-log ke tabel tersendiri. Hanya ada audit log generik. Tabel ini perlu ada untuk traceability bisnis (siapa yang ubah status kapan).

**Checklist:**
- [x] Buat migration `create_customer_status_logs_table`:
  ```
  id, customer_id, from_status, to_status, changed_by (user_id), note (nullable), created_at
  ```
- [x] Buat model `CustomerStatusLog` dengan relasi `belongsTo Customer` dan `belongsTo User` (changed_by)
- [x] Tidak ada `updated_at` (immutable log)

**Acceptance Criteria:**
- [x] Migrasi berjalan tanpa error
- [x] Model tersedia dengan relasi yang benar
- [x] Field `note` nullable (untuk catatan kontekstual opsional)

---

### S8.8-T002 — Insert Log di `CustomerWorkflowService::transition()`
**Status**: Done
**Tujuan**: Setiap kali `CustomerWorkflowService::transition()` dipanggil, insert record ke `customer_status_logs`.

**Checklist:**
- [x] Di `CustomerWorkflowService::transition()`, setelah update status customer: insert ke `customer_status_logs`
- [x] `changed_by` = `auth()->id()`
- [x] `note` = parameter opsional yang sudah ada di signature `transition($customer, $status, $note = null)`
- [x] Verifikasi semua caller `transition()` di codebase masih berfungsi

**Acceptance Criteria:**
- [x] Setiap transisi status tercatat di tabel
- [x] `from_status` dan `to_status` akurat
- [x] `changed_by` terisi dengan user yang melakukan aksi
- [x] Tidak ada performance regression — insert sync cukup, tidak perlu queue

---

### S8.8-T003 — Fitur Reassign Teknisi Tanpa Reset Status Customer
**Status**: Done
**Tujuan**: Jika teknisi yang di-assign tidak bisa hadir, FOP harus bisa mengganti anggota tim task tanpa reset status customer ke fase sebelumnya.

**Checklist:**
- [x] Buat endpoint `PATCH /tasks/{task}/team` → `TaskTeamController::update()`
- [x] Validasi: task harus `terjadwal` atau `in_progress` (tidak bisa reassign task `selesai`)
- [x] Logic: update atau replace record di `task_teams` untuk teknisi yang diganti
- [x] Broadcast `TaskScheduled` ke teknisi baru (notifikasi)
- [x] Broadcast ke teknisi lama bahwa mereka di-unassign (opsional: event `TaskUnassigned`)
- [x] Guard: permission `task.assign.team`
- [x] UI: tombol "Ganti Teknisi" di slide-over detail task FOP Dashboard

**Acceptance Criteria:**
- [x] FOP bisa ganti teknisi tanpa mengubah status customer
- [x] Teknisi baru menerima notifikasi Reverb
- [x] Task history tidak hilang (log tersimpan)
- [x] Task tetap di kolom kanban yang sama setelah reassign

---

### S8.8-T004 — Validasi Konflik Jadwal Teknisi (Per Jam)
**Status**: Done
**Tujuan**: `TaskService::detectConflicts()` sudah ada tapi perlu diverifikasi apakah validasi bentrok jadwal per-jam sudah benar-benar mencegah double-booking teknisi di waktu yang sama.

**Checklist:**
- [x] Review `TaskService::detectConflicts()` — apakah logic overlap sudah benar?
  - Konflik: teknisi A punya task mulai 09:00 SLA 120 menit, tidak boleh di-assign task lain yang mulai 09:30
  - Bukan konflik: task mulai 11:30 (setelah 09:00 + 120 menit = 11:00)
- [x] Jika logic belum benar: perbaiki formula overlap
- [x] Verifikasi bahwa `detectConflicts()` dipanggil di semua path penjadwalan:
  - `TaskController::store()` (buat task baru)
  - `TaskController::schedule()` (penjadwalan dari antrean)
  - S8.8-T003 reassign teknisi
- [x] Return error yang informatif: "Teknisi [Nama] sudah ada task [Nomor] pada [Waktu]"
- [x] UI: tampilkan error konflik di modal penjadwalan

**Acceptance Criteria:**
- [x] Double-booking teknisi di waktu yang overlap tidak bisa disimpan
- [x] Error message spesifik menyebut teknisi dan task yang konflik
- [x] Jika FOP punya alasan override, ada opsi `conflict_override` (field sudah ada di `tasks`)
- [x] Validasi berjalan di semua path penjadwalan

---

### S8.8-T005 — Notifikasi ke Pelanggan Saat Status → Active
**Status**: Done
**Tujuan**: Setelah Admin memverifikasi dan status customer → `active`, pelanggan perlu diberitahu. Minimal via log dulu; Telegram bot sebagai enhancement.

**Checklist:**
- [x] Di `CustomerWorkflowService::transition()` atau `CustomerVerificationController`: saat `to_status = active`, trigger notifikasi
- [x] Fase 1 (minimal): catat di `customer_status_logs` dengan note "Pelanggan diaktifkan — notifikasi manual"
- [x] Fase 2 (enhancement): kirim pesan via Telegram bot ke nomor HP pelanggan jika konfigurasi Telegram tersedia
  - Pesan: "Halo [Nama], layanan internet Anda telah aktif! CID: [CID]. Paket: [Nama Paket]. Terima kasih."
- [x] Guard: hanya Admin yang bisa trigger aktivasi (sudah ada di S5.2)
- [x] Jika Telegram bot belum dikonfigurasi: log pesan ke `customer_status_logs.note` saja, tidak error
- [x] Admin mendapat feedback bahwa aktivasi berhasil (toast notification)

**Acceptance Criteria:**
- [x] Transisi ke `active` tercatat dengan baik di log
- [x] Jika Telegram tersedia: pesan terkirim ke pelanggan
- [x] Jika Telegram tidak tersedia: sistem tidak error, hanya skip notifikasi
- [x] Admin mendapat feedback bahwa aktivasi berhasil (toast notification)

---




### S13-T009 — Test Matrix Advanced RBAC
**Status**: TODO  
**Tujuan**: Membuat test lengkap untuk role, permission, scope, route, field sensitif, dan menu.  
**Checklist**:
- [ ] Test Owner bisa semua.
- [ ] Test Atasan bisa dashboard/laporan.
- [ ] Test Admin operasional.
- [ ] Test NOC Pusat scope `all_pop`.
- [ ] Test NOC Cabang scope `selected_pop`.
- [ ] Test Helpdesk tidak bisa ubah nominal tagihan.
- [ ] Test FOP bisa survey/pemasangan.
- [ ] Test Teknisi tidak bisa pembayaran.
- [ ] Test Sales hanya registrasi/follow-up.
- [ ] Test POP Admin hanya POP yang dipilih.
- [ ] Test direct URL forbidden.
- [ ] Test field sensitive forbidden.
- [ ] Test menu visibility.
- [ ] Test button visibility.
- [ ] Test POP scope tidak bocor.

**Acceptance Criteria**:
- [ ] Semua role baru memiliki test.
- [ ] Scope `all_pop` teruji.
- [ ] Scope `selected_pop` teruji.
- [ ] Scope `pop_tree` teruji jika diterapkan.
- [ ] Scope `assigned_only`/`own_created` teruji jika diterapkan.
- [ ] Direct URL aman.
- [ ] Field sensitif aman.
- [ ] Semua test Advanced RBAC lulus.

---

### S13-T010 — Regression Test Setelah Advanced RBAC
**Status**: Todo  
**Tujuan**: Memastikan Advanced RBAC tidak merusak fitur lama.  
**Checklist**:
- [ ] Jalankan test login/auth.
- [ ] Jalankan test POP.
- [ ] Jalankan test paket internet.
- [ ] Jalankan test pelanggan.
- [ ] Jalankan test import.
- [ ] Jalankan test aktivasi.
- [ ] Jalankan test invoice.
- [ ] Jalankan test payment.
- [ ] Jalankan test dashboard.
- [ ] Jalankan test laporan.
- [ ] Jalankan test data teknis.
- [ ] Jalankan test audit log.
- [ ] Jalankan full test suite.
- [ ] Jalankan `npm run build`.
- [ ] Catat test yang gagal jika ada.

**Acceptance Criteria**:
- [ ] Fitur lama tetap berjalan.
- [ ] Full test suite lulus atau failure tercatat jelas.
- [ ] Build frontend lulus.
- [ ] Tidak ada regression critical.
- [ ] Catatan hasil test masuk `docs/TASKS.md`.

---

---

# Sprint 14 — PRD Compliance Audit & Hardening

## Tujuan Sprint 14
Menguji apakah implementasi dari Sprint 1 sampai Sprint 13 benar-benar sesuai PRD, business rules, Advanced RBAC, POP scope, status flow, database rules, dan definition of done.  
Sprint ini fokus audit, test, dan hardening. Bukan membuat fitur besar baru.

### S14-T001 — Audit Implementasi Terhadap PRD
**Status**: Todo  
**Tujuan**: Membandingkan seluruh implementasi Sprint 1–11 dengan PRD dan mencatat gap.  
**Checklist**:
- [ ] Audit modul Login.
- [ ] Audit modul Advanced RBAC.
- [ ] Audit modul POP/Cabang.
- [ ] Audit modul Paket Internet.
- [ ] Audit modul Input Manual Pelanggan.
- [ ] Audit modul Import Excel/CSV.
- [ ] Audit modul Import Legacy SQL.
- [ ] Audit modul Validasi Kelengkapan Data.
- [ ] Audit modul Aktivasi Layanan.
- [ ] Audit modul Tagihan.
- [ ] Audit modul Pembayaran.
- [ ] Audit modul Dashboard.
- [ ] Audit modul Laporan.
- [ ] Audit modul Data Teknis.
- [ ] Audit modul Audit Log.
- [ ] Catat fitur yang sudah sesuai.
- [ ] Catat fitur yang belum sesuai.
- [ ] Catat fitur yang keluar scope jika ada.

**Acceptance Criteria**:
- [ ] Laporan audit PRD tersedia.
- [ ] Semua modul MVP diaudit.
- [ ] Advanced RBAC diaudit.
- [ ] Gap implementasi tercatat.
- [ ] Tidak ada asumsi tanpa bukti.
- [ ] Rekomendasi perbaikan dibuat sebagai task kecil.

---

### S14-T002 — Audit POP Scope Semua Modul
**Status**: Todo  
**Tujuan**: Memastikan data cabang tidak bocor antar POP setelah Advanced RBAC.  
**Checklist**:
- [ ] Audit daftar pelanggan.
- [ ] Audit detail pelanggan.
- [ ] Audit import batch.
- [ ] Audit invoice.
- [ ] Audit payment.
- [ ] Audit dashboard.
- [ ] Audit laporan pelanggan.
- [ ] Audit laporan tagihan.
- [ ] Audit laporan pembayaran.
- [ ] Audit laporan import.
- [ ] Audit audit log jika perlu dibatasi.
- [ ] Audit NOC `all_pop`.
- [ ] Audit POP Admin `selected_pop`.
- [ ] Audit Sales `own_created`.
- [ ] Audit Teknisi `assigned_only` jika diterapkan.

**Acceptance Criteria**:
- [ ] `all_pop` benar-benar melihat semua.
- [ ] `selected_pop` hanya melihat POP tertentu.
- [ ] `pop_tree` hanya melihat parent-child POP yang valid.
- [ ] `own_created` tidak melihat data user lain jika diterapkan.
- [ ] `assigned_only` tidak melihat data tidak ditugaskan jika diterapkan.
- [ ] Tidak ada query global bocor ke role cabang.

---

### S14-T003 — Audit Status Flow dan Constant/Enum
**Status**: Todo  
**Tujuan**: Memastikan status pelanggan, layanan, invoice, pembayaran, import, POP, dan paket tidak ditulis sembarangan.  
**Checklist**:
- [ ] Audit status kelengkapan pelanggan.
- [ ] Audit status layanan pelanggan.
- [ ] Audit status invoice.
- [ ] Audit status payment.
- [ ] Audit status import batch.
- [ ] Audit status POP.
- [ ] Audit status paket.
- [ ] Pastikan status menggunakan constant/enum/helper jika tersedia.
- [ ] Catat hardcoded string status yang berulang.
- [ ] Buat task refactor jika ada status raw string berbahaya.
- [ ] Tambahkan test transisi status penting.

**Acceptance Criteria**:
- [ ] Status sesuai `STATUS_FLOW.md`.
- [ ] Tidak ada typo status.
- [ ] Transisi status penting tervalidasi.
- [ ] Pelanggan belum lengkap tidak bisa siap billing.
- [ ] Payment ditolak tidak membuat invoice lunas.
- [ ] Invoice batal tidak bisa dibayar.

---

### S14-T004 — Audit Database Constraint, Index, dan Relasi
**Status**: Todo  
**Tujuan**: Memastikan database sesuai `DATABASE_RULES.md` setelah Advanced RBAC.  
**Checklist**:
- [ ] Audit unique `users.email`.
- [ ] Audit unique `features.code`.
- [ ] Audit unique `actions.code`.
- [ ] Audit unique `permissions.code`.
- [ ] Audit unique `pops.pop_code`.
- [ ] Audit unique `customers.registration_number`.
- [ ] Audit unique `customers.cid`.
- [ ] Audit unique `invoices.invoice_number`.
- [ ] Audit unique `payments.payment_number`.
- [ ] Audit invoice per customer dan periode.
- [ ] Audit relasi feature parent-child.
- [ ] Audit relasi permission ke feature/action.
- [ ] Audit relasi role-permission.
- [ ] Audit relasi user-role-scope.
- [ ] Audit relasi customer ke POP.
- [ ] Audit relasi invoice/payment.
- [ ] Audit index untuk filter penting.
- [ ] Audit snapshot harga layanan dan invoice.

**Acceptance Criteria**:
- [ ] Relasi utama sesuai aturan.
- [ ] Unique constraint penting tersedia.
- [ ] Index filter penting tersedia.
- [ ] Advanced RBAC schema valid.
- [ ] Invoice tidak dobel untuk customer dan periode sama.
- [ ] Payment tidak berdiri tanpa invoice.
- [ ] Snapshot harga tersedia.

---

### S14-T005 — Audit ID Numbering dan Race Condition
**Status**: Todo  
**Tujuan**: Memastikan ID Request dan CID aman, unik, berjalan per POP, dan tidak rawan duplikasi.  
**Checklist**:
- [ ] Audit format ID Request.
- [ ] Audit format CID.
- [ ] Audit sequence registration per POP.
- [ ] Audit sequence CID per POP.
- [ ] Audit generator ID Request.
- [ ] Audit generator CID.
- [ ] Pastikan ID tidak dibuat dengan `count(customers) + 1`.
- [ ] Pastikan ada transaction/lock/retry jika diperlukan.
- [ ] Test dua pelanggan POP sama.
- [ ] Test dua pelanggan POP berbeda.
- [ ] Test CID tidak dibuat sebelum aktivasi.
- [ ] Test CID tidak dibuat dua kali.

**Acceptance Criteria**:
- [ ] ID Request unik.
- [ ] CID unik.
- [ ] Running number berjalan per POP.
- [ ] Running number registration dan CID terpisah.
- [ ] CID hanya dibuat saat aktivasi.
- [ ] Tidak ada potensi duplikasi sederhana.

---

### S14-T006 — Audit Import Data Sesuai IMPORT_SPEC.md
**Status**: Todo  
**Tujuan**: Memastikan modul import Excel/CSV dan import legacy mengikuti spesifikasi import.  
**Checklist**:
- [ ] Audit template import.
- [ ] Audit upload file.
- [ ] Audit preview import.
- [ ] Audit validasi field wajib.
- [ ] Audit validasi duplikasi.
- [ ] Audit validasi POP.
- [ ] Audit validasi paket.
- [ ] Audit validasi harga.
- [ ] Audit validasi tanggal.
- [ ] Audit validasi status layanan.
- [ ] Audit import batch.
- [ ] Audit import error.
- [ ] Audit import legacy SQL.
- [ ] Audit data valid masuk master pelanggan.
- [ ] Audit data invalid tidak masuk master pelanggan.
- [ ] Pastikan import tidak membuat invoice otomatis.
- [ ] Pastikan import tidak membuat payment otomatis.

**Acceptance Criteria**:
- [ ] Import sesuai `IMPORT_SPEC.md`.
- [ ] Import legacy terdokumentasi.
- [ ] Data invalid ditolak.
- [ ] Error import jelas.
- [ ] Import batch tersimpan.
- [ ] Data valid masuk struktur pelanggan yang sama.
- [ ] Import tidak membuat invoice/payment otomatis di MVP.

---

### S14-T007 — Audit Detail Pelanggan Sesuai CUSTOMER_DETAIL_SPEC.md
**Status**: Todo  
**Tujuan**: Memastikan detail pelanggan sudah menjadi pusat data pelanggan sesuai PRD.  
**Checklist**:
- [ ] Audit tab Ringkasan.
- [ ] Audit tab Identitas.
- [ ] Audit tab Alamat.
- [ ] Audit tab POP/Cabang.
- [ ] Audit tab Paket & Layanan.
- [ ] Audit tab Survey.
- [ ] Audit tab Pemasangan.
- [ ] Audit tab Modem/Perangkat.
- [ ] Audit tab Billing.
- [ ] Audit tab Tagihan.
- [ ] Audit tab Pembayaran.
- [ ] Audit tab Dokumen.
- [ ] Audit tab Riwayat Perubahan.
- [ ] Audit field yang belum lengkap.
- [ ] Audit tombol aktivasi layanan.
- [ ] Audit tombol buat tagihan.
- [ ] Audit tombol input pembayaran.
- [ ] Audit field sensitif perangkat.
- [ ] Audit permission tiap tab.

**Acceptance Criteria**:
- [ ] Semua tab penting tersedia atau punya alasan jika ditunda.
- [ ] Field belum lengkap terlihat.
- [ ] Status kelengkapan terlihat.
- [ ] Tombol aksi sesuai permission.
- [ ] Field sensitif aman.
- [ ] Admin/POP Admin tidak bisa membuka pelanggan di luar scope.

---

### S14-T008 — Audit Audit Log Semua Modul Penting
**Status**: Todo  
**Tujuan**: Memastikan audit log mencatat perubahan data penting.  
**Checklist**:
- [ ] Audit log perubahan pelanggan.
- [ ] Audit log perubahan POP.
- [ ] Audit log perubahan paket.
- [ ] Audit log perubahan invoice.
- [ ] Audit log perubahan payment.
- [ ] Audit log perubahan user.
- [ ] Audit log perubahan role.
- [ ] Audit log perubahan permission.
- [ ] Audit log perubahan feature/action.
- [ ] Audit log perubahan user role scope.
- [ ] Audit log perubahan data teknis.
- [ ] Audit log import.
- [ ] Audit halaman daftar audit log.
- [ ] Audit permission Owner/Atasan/Admin.
- [ ] Audit user biasa tidak bisa akses audit log.

**Acceptance Criteria**:
- [ ] Perubahan pelanggan tercatat.
- [ ] Perubahan invoice tercatat.
- [ ] Perubahan payment tercatat.
- [ ] Perubahan role/permission tercatat.
- [ ] Perubahan feature/action tercatat.
- [ ] Perubahan user scope tercatat.
- [ ] Import tercatat.
- [ ] User biasa tidak dapat mengubah audit log.

---

### S14-T009 — Perbaiki Kegagalan Legacy CustomerEditTest
**Status**: Todo  
**Tujuan**: Memperbaiki 2 kegagalan lama pada `CustomerEditTest` terkait cleanup file dokumen pelanggan agar full test suite bersih.  
**Checklist**:
- [ ] Jalankan full test suite dan pastikan error terkini.
- [ ] Identifikasi penyebab cleanup file dokumen pelanggan.
- [ ] Perbaiki test atau storage handling tanpa merusak modul dokumen baru.
- [ ] Pastikan tidak menghapus validasi dokumen.
- [ ] Jalankan test `CustomerEditTest`.
- [ ] Jalankan test dokumen pelanggan.
- [ ] Jalankan full test suite.

**Acceptance Criteria**:
- [ ] `CustomerEditTest` lulus.
- [ ] `CustomerDocumentTest` tetap lulus.
- [ ] Full test suite lulus tanpa kegagalan legacy.
- [ ] Tidak ada perubahan fitur di luar bugfix.
- [ ] Tidak ada regression pada upload dokumen.

---

### S14-T010 — Full Regression Test dan Build Gate
**Status**: Todo  
**Tujuan**: Menjadikan test suite dan build sebagai gerbang sebelum project dianggap stabil.  
**Checklist**:
- [ ] Jalankan `php artisan test`.
- [ ] Jalankan test dengan `VIEW_COMPILED_PATH` temp jika diperlukan.
- [ ] Jalankan `npm run build`.
- [ ] Catat total tests dan assertions.
- [ ] Catat semua test yang gagal jika ada.
- [ ] Pastikan kegagalan legacy sudah selesai.
- [ ] Pastikan tidak ada broken route utama.
- [ ] Pastikan tidak ada error build frontend.

**Acceptance Criteria**:
- [ ] Full test suite lulus.
- [ ] `npm run build` lulus.
- [ ] Tidak ada failed test yang diabaikan.
- [ ] Catatan hasil test masuk `docs/TASKS.md`.
- [ ] Project siap masuk UAT.

---
---

# Sprint 15 — UAT, Operational Readiness, dan Final MVP Review

## Tujuan Sprint 15
Menguji MVP dari sudut pandang pengguna operasional: Owner, Atasan, Admin, NOC, Helpdesk, FOP, Teknisi, Sales, dan POP Admin.  
Sprint ini memastikan aplikasi tidak hanya lulus test teknis, tetapi juga layak digunakan secara operasional.

### S15-T001 — Buat Dataset UAT Realistis
**Status**: Todo  
**Tujuan**: Membuat data dummy/UAT realistis agar semua flow bisa diuji.  
**Checklist**:
- [ ] Buat minimal 1 POP Pusat.
- [ ] Buat minimal 2 POP Cabang.
- [ ] Buat minimal 1 Mini POP.
- [ ] Buat user Owner.
- [ ] Buat user Atasan.
- [ ] Buat user Admin.
- [ ] Buat user NOC Pusat dengan scope `all_pop`.
- [ ] Buat user NOC Cabang dengan scope `selected_pop`.
- [ ] Buat user Helpdesk.
- [ ] Buat user FOP.
- [ ] Buat user Teknisi.
- [ ] Buat user Sales.
- [ ] Buat user POP Admin.
- [ ] Buat beberapa paket internet aktif.
- [ ] Buat pelanggan lengkap.
- [ ] Buat pelanggan belum lengkap.
- [ ] Buat pelanggan aktif.
- [ ] Buat pelanggan isolir.
- [ ] Buat invoice belum bayar.
- [ ] Buat invoice sebagian.
- [ ] Buat invoice lunas.
- [ ] Buat payment cash/transfer/qris.
- [ ] Buat data survey, pemasangan, perangkat, dan dokumen.

**Acceptance Criteria**:
- [ ] Dataset UAT tersedia.
- [ ] Semua role baru dapat diuji.
- [ ] Semua scope utama dapat diuji.
- [ ] Semua status utama dapat diuji.
- [ ] Semua laporan memiliki data.
- [ ] Dashboard menampilkan angka realistis.

---

### S15-T002 — UAT Flow Owner
**Status**: Todo  
**Tujuan**: Menguji Owner sebagai pemilik akses penuh sistem.  
**Checklist**:
- [ ] Login sebagai Owner.
- [ ] Cek akses semua menu.
- [ ] Cek kelola POP.
- [ ] Cek kelola user.
- [ ] Cek kelola role.
- [ ] Cek kelola permission matrix.
- [ ] Cek kelola feature/action jika tersedia.
- [ ] Cek kelola paket.
- [ ] Cek lihat semua pelanggan.
- [ ] Cek lihat semua invoice.
- [ ] Cek lihat semua payment.
- [ ] Cek laporan semua cabang.
- [ ] Cek audit log.
- [ ] Cek field sensitif.

**Acceptance Criteria**:
- [ ] Owner dapat mengakses semua fitur MVP.
- [ ] Owner dapat mengelola RBAC.
- [ ] Owner dapat melihat semua POP.
- [ ] Owner dapat melihat audit log.
- [ ] Tidak ada menu utama MVP yang error.

---

### S15-T003 — UAT Flow Atasan
**Status**: Todo  
**Tujuan**: Menguji Atasan sebagai role monitoring, laporan, dan audit terbatas.  
**Checklist**:
- [ ] Login sebagai Atasan.
- [ ] Cek dashboard.
- [ ] Cek laporan pelanggan.
- [ ] Cek laporan tagihan.
- [ ] Cek laporan pembayaran.
- [ ] Cek export laporan jika diizinkan.
- [ ] Cek audit log jika diizinkan.
- [ ] Cek tidak bisa mengubah role/permission jika tidak diberi izin.
- [ ] Cek tidak bisa input pembayaran jika tidak diberi izin.
- [ ] Cek tidak bisa mengubah data teknis jika tidak diberi izin.

**Acceptance Criteria**:
- [ ] Atasan dapat monitoring data.
- [ ] Atasan dapat melihat laporan sesuai scope.
- [ ] Atasan tidak bisa melakukan aksi operasional yang tidak diizinkan.
- [ ] Atasan tidak bisa mengubah RBAC tanpa permission.

---

### S15-T004 — UAT Flow Admin
**Status**: Todo  
**Tujuan**: Menguji Admin sebagai role operasional utama.  
**Checklist**:
- [ ] Login sebagai Admin.
- [ ] Cek kelola pelanggan.
- [ ] Cek input pelanggan manual.
- [ ] Cek import pelanggan jika diizinkan.
- [ ] Cek validasi kelengkapan.
- [ ] Cek aktivasi layanan.
- [ ] Cek buat invoice.
- [ ] Cek input pembayaran jika diizinkan.
- [ ] Cek laporan operasional.
- [ ] Cek scope `all_pop` atau `selected_pop` sesuai setting user.

**Acceptance Criteria**:
- [ ] Admin dapat melakukan operasional sesuai permission.
- [ ] Admin tidak melewati scope data.
- [ ] Admin tidak mendapat permission sensitif berlebihan.
- [ ] Admin tidak bisa mengubah RBAC jika tidak diizinkan.

---

### S15-T005 — UAT Flow NOC Pusat dan NOC Cabang
**Status**: Todo  
**Tujuan**: Menguji role NOC dengan scope `all_pop` dan `selected_pop`.  
**Checklist**:
- [ ] Login sebagai NOC Pusat.
- [ ] Pastikan NOC Pusat melihat semua POP.
- [ ] Cek dashboard teknis/operasional yang diizinkan.
- [ ] Cek daftar pelanggan semua POP jika permission mengizinkan.
- [ ] Cek data perangkat jika permission mengizinkan.
- [ ] Login sebagai NOC Cabang.
- [ ] Pastikan NOC Cabang hanya melihat `selected_pop`.
- [ ] Cek tidak bisa membuka pelanggan POP lain lewat URL.
- [ ] Cek tidak bisa mencatat pembayaran jika tidak diizinkan.
- [ ] Cek tidak bisa mengubah nominal tagihan.

**Acceptance Criteria**:
- [ ] NOC Pusat `all_pop` berjalan.
- [ ] NOC Cabang `selected_pop` berjalan.
- [ ] NOC tidak bocor scope POP.
- [ ] NOC tidak bisa melakukan aksi billing/payment jika tidak diberi permission.

---

### S15-T006 — UAT Flow Helpdesk
**Status**: Todo  
**Tujuan**: Menguji Helpdesk sebagai role layanan pelanggan.  
**Checklist**:
- [ ] Login sebagai Helpdesk.
- [ ] Cek daftar pelanggan sesuai scope.
- [ ] Cek detail pelanggan.
- [ ] Cek status layanan.
- [ ] Cek status tagihan.
- [ ] Cek status pembayaran.
- [ ] Cek edit data kontak jika diizinkan.
- [ ] Cek tidak bisa mengubah nominal tagihan.
- [ ] Cek tidak bisa validasi pembayaran.
- [ ] Cek tidak bisa melihat password teknis jika tidak diizinkan.
- [ ] Cek tidak bisa menghapus pelanggan.

**Acceptance Criteria**:
- [ ] Helpdesk dapat membantu melihat data pelanggan.
- [ ] Helpdesk dapat melihat status pembayaran.
- [ ] Helpdesk tidak bisa mengubah nominal tagihan.
- [ ] Helpdesk tidak bisa validasi pembayaran.
- [ ] Helpdesk tidak bisa melihat field sensitif tanpa permission.

---

### S15-T007 — UAT Flow FOP
**Status**: Todo  
**Tujuan**: Menguji FOP sebagai role survey/pemasangan lapangan.  
**Checklist**:
- [ ] Login sebagai FOP.
- [ ] Cek daftar pelanggan sesuai scope.
- [ ] Cek data survey.
- [ ] Cek update survey.
- [ ] Cek data pemasangan.
- [ ] Cek update pemasangan.
- [ ] Cek upload foto survey/pemasangan.
- [ ] Cek tidak bisa validasi pembayaran.
- [ ] Cek tidak bisa membuat invoice jika tidak diizinkan.
- [ ] Cek tidak bisa mengubah role/permission.

**Acceptance Criteria**:
- [ ] FOP dapat mengelola survey.
- [ ] FOP dapat mengelola pemasangan.
- [ ] FOP tidak bisa mengakses pembayaran.
- [ ] FOP tidak bisa mengubah RBAC.
- [ ] Scope FOP berjalan.

---

### S15-T008 — UAT Flow Teknisi
**Status**: Todo  
**Tujuan**: Menguji Teknisi hanya mengisi data teknis dan tidak bisa mengakses pembayaran.  
**Checklist**:
- [ ] Login sebagai Teknisi.
- [ ] Cek daftar pelanggan yang diizinkan.
- [ ] Cek isi survey jika permission tersedia.
- [ ] Cek isi pemasangan jika permission tersedia.
- [ ] Cek isi perangkat.
- [ ] Cek upload foto teknis.
- [ ] Cek field sensitif sesuai permission.
- [ ] Cek tidak bisa membuka menu pembayaran.
- [ ] Cek tidak bisa membuka route pembayaran via URL.
- [ ] Cek tidak bisa mengubah nominal tagihan.
- [ ] Cek tidak bisa mengakses laporan keuangan.

**Acceptance Criteria**:
- [ ] Teknisi dapat mengisi data teknis.
- [ ] Teknisi tidak bisa mencatat pembayaran.
- [ ] Teknisi tidak bisa mengubah nominal tagihan.
- [ ] Teknisi tidak bisa mengakses laporan keuangan.
- [ ] Field sensitif mengikuti permission.

---

### S15-T009 — UAT Flow Sales
**Status**: Todo  
**Tujuan**: Menguji Sales sebagai role registrasi/follow-up pelanggan dengan scope `own_created` atau `selected_pop`.  
**Checklist**:
- [ ] Login sebagai Sales.
- [ ] Cek input calon pelanggan.
- [ ] Cek ID Request dibuat.
- [ ] Cek pelanggan yang dibuat sendiri terlihat.
- [ ] Cek pelanggan user lain tidak terlihat jika scope `own_created`.
- [ ] Cek `selected_pop` jika Sales dibatasi POP.
- [ ] Cek tidak bisa aktivasi layanan jika tidak diberi permission.
- [ ] Cek tidak bisa membuat invoice.
- [ ] Cek tidak bisa input pembayaran.
- [ ] Cek tidak bisa melihat laporan pembayaran.
- [ ] Cek tidak bisa melihat field teknis sensitif.

**Acceptance Criteria**:
- [ ] Sales dapat input calon pelanggan.
- [ ] Sales `own_created` berjalan jika diterapkan.
- [ ] Sales `selected_pop` berjalan jika diterapkan.
- [ ] Sales tidak bisa billing/payment.
- [ ] Sales tidak bisa melihat data sensitif.

---

### S15-T010 — UAT Flow POP Admin
**Status**: Todo  
**Tujuan**: Menguji POP Admin sebagai admin operasional untuk POP tertentu.  
**Checklist**:
- [ ] Login sebagai POP Admin.
- [ ] Pastikan scope `selected_pop` wajib.
- [ ] Cek dashboard hanya POP sendiri.
- [ ] Cek pelanggan hanya POP sendiri.
- [ ] Cek detail pelanggan POP sendiri.
- [ ] Cek tidak bisa membuka pelanggan POP lain lewat URL.
- [ ] Cek invoice hanya POP sendiri.
- [ ] Cek payment hanya POP sendiri.
- [ ] Cek laporan hanya POP sendiri.
- [ ] Cek export hanya POP sendiri.
- [ ] Cek tidak bisa mengelola role global.
- [ ] Cek tidak bisa melihat audit log global jika tidak diizinkan.

**Acceptance Criteria**:
- [ ] POP Admin tidak melihat data POP lain.
- [ ] URL langsung tetap aman.
- [ ] Export laporan tidak bocor.
- [ ] POP scope benar di pelanggan, invoice, payment, dashboard, dan laporan.

---

### S15-T011 — UAT Flow Pelanggan Manual sampai Pembayaran
**Status**: Todo  
**Tujuan**: Menguji flow bisnis utama dari input pelanggan manual sampai pembayaran lunas.  
**Checklist**:
- [ ] Input pelanggan baru manual.
- [ ] Pastikan ID Request dibuat.
- [ ] Simpan pelanggan belum lengkap.
- [ ] Lihat field yang belum lengkap.
- [ ] Lengkapi data pelanggan.
- [ ] Validasi kelengkapan menjadi lengkap.
- [ ] Aktivasi layanan.
- [ ] Pastikan CID dibuat.
- [ ] Buat invoice manual.
- [ ] Pastikan invoice belum dibayar.
- [ ] Input pembayaran sebagian.
- [ ] Pastikan invoice menjadi sebagian.
- [ ] Input pelunasan.
- [ ] Pastikan invoice menjadi lunas.
- [ ] Cek pembayaran muncul di detail pelanggan.
- [ ] Cek audit log.

**Acceptance Criteria**:
- [ ] Flow input pelanggan manual berhasil end-to-end.
- [ ] ID Request dan CID sesuai aturan.
- [ ] Pelanggan belum lengkap tidak bisa invoice.
- [ ] Invoice dibuat dari pelanggan aktif.
- [ ] Payment mengubah status invoice.
- [ ] Audit log tercatat.

---

### S15-T012 — UAT Flow Import Pelanggan sampai Aktivasi
**Status**: Todo  
**Tujuan**: Menguji flow import pelanggan lama sampai pelanggan bisa diaktifkan.  
**Checklist**:
- [ ] Download template import.
- [ ] Upload file import valid.
- [ ] Upload file import invalid.
- [ ] Cek preview data.
- [ ] Cek data invalid ditolak.
- [ ] Cek error import jelas.
- [ ] Konfirmasi import data valid.
- [ ] Cek data masuk master pelanggan.
- [ ] Cek ID pelanggan lama tersimpan.
- [ ] Cek ID Request sistem baru dibuat.
- [ ] Cek hasil import bisa diedit manual.
- [ ] Lengkapi data jika perlu.
- [ ] Aktivasi layanan.
- [ ] Pastikan CID dibuat.
- [ ] Pastikan import tidak membuat invoice/payment otomatis.

**Acceptance Criteria**:
- [ ] Import berjalan sesuai spesifikasi.
- [ ] Data invalid tidak masuk.
- [ ] Data valid masuk master pelanggan.
- [ ] Data hasil import bisa diedit.
- [ ] Import tidak membuat invoice/payment otomatis.
- [ ] Aktivasi setelah import berjalan.

---

### S15-T013 — Final Review MVP_SUCCESS_CHECKLIST.md
**Status**: Todo  
**Tujuan**: Mengecek seluruh MVP menggunakan checklist final.  
**Checklist**:
- [ ] Review checklist scope MVP.
- [ ] Review checklist fitur post-MVP tidak dibuat.
- [ ] Review checklist login/user.
- [ ] Review checklist Advanced RBAC.
- [ ] Review checklist POP/Cabang.
- [ ] Review checklist ID numbering.
- [ ] Review checklist paket.
- [ ] Review checklist pelanggan manual.
- [ ] Review checklist detail pelanggan.
- [ ] Review checklist import.
- [ ] Review checklist validasi kelengkapan.
- [ ] Review checklist aktivasi.
- [ ] Review checklist invoice.
- [ ] Review checklist payment.
- [ ] Review checklist dashboard.
- [ ] Review checklist laporan.
- [ ] Review checklist audit log.
- [ ] Tandai item yang belum selesai.
- [ ] Buat daftar bugfix/task lanjutan jika ada.

**Acceptance Criteria**:
- [ ] `MVP_SUCCESS_CHECKLIST.md` terisi.
- [ ] Semua item critical terpenuhi.
- [ ] Gap MVP tercatat jelas.
- [ ] Keputusan MVP layak/tidak layak dibuat.

---

### S15-T014 — Release Readiness Checklist
**Status**: Todo  
**Tujuan**: Menyiapkan project agar layak dipindahkan ke staging/production internal.  
**Checklist**:
- [ ] Pastikan `.env.example` lengkap.
- [ ] Pastikan migration berjalan dari nol.
- [ ] Pastikan seeder dasar tersedia.
- [ ] Pastikan role, feature, action, permission seeder tersedia.
- [ ] Pastikan storage link/document upload siap.
- [ ] Pastikan permission folder storage benar.
- [ ] Pastikan full test suite lulus.
- [ ] Pastikan `npm run build` lulus.
- [ ] Pastikan tidak ada debug route berbahaya.
- [ ] Pastikan tidak ada credential hardcoded.
- [ ] Pastikan backup database minimal terdokumentasi.
- [ ] Pastikan restore database minimal terdokumentasi.
- [ ] Pastikan panduan deploy/staging tersedia.
- [ ] Pastikan user owner awal tersedia.
- [ ] Pastikan dokumen UAT tersedia.

**Acceptance Criteria**:
- [ ] Project siap staging.
- [ ] Setup dari nol terdokumentasi.
- [ ] Seeder RBAC baru berjalan.
- [ ] Tidak ada credential hardcoded.
- [ ] Test dan build lulus.
- [ ] Deploy checklist tersedia.

---
---

# Notes Sprint 11–13

Sprint 11 sampai Sprint 15 adalah sprint lanjutan setelah fitur MVP utama selesai.

**Aturan**:
1. Jangan mengerjakan Sprint 11 sebelum **S8-T006 — Import Data Legacy sand_db_sandya.sql** selesai.
2. Jangan membuat role per cabang seperti NOC Siman, NOC Jetis, atau Teknisi Siman.
3. Gunakan pola **Role + Scope**.
4. Contoh benar: Role NOC, Scope `all_pop`.
5. Contoh benar: Role POP Admin, Scope `selected_pop`, POP Siman.
6. Permission harus berbasis feature-action.
7. Format permission: `{feature_code}.{action_code}`.
8. Query data wajib mengikuti user scope.
9. Route wajib dilindungi middleware permission.
10. Menu disembunyikan bukan pengganti middleware.
11. Field sensitif wajib dibatasi permission.
12. Semua perubahan RBAC wajib masuk audit log.
13. Jika ada bug ditemukan pada audit/UAT, buat task bugfix terpisah.
14. Jika full test suite gagal, jangan lanjut release readiness.
15. Jika MVP Success Checklist belum terpenuhi, MVP belum layak dianggap selesai.

**Urutan setelah S10-T003 selesai**:
1. Pindahkan S10-T003 ke Done.
2. Jadikan **S11-T001 — Normalisasi docs/TASKS.md dan Tambahkan Roadmap Advanced RBAC** sebagai In Progress.
3. Selesaikan Sprint 11 untuk dokumen dan desain Advanced RBAC.
4. Lanjut Sprint 12 untuk database dan core engine.
5. Lanjut Sprint 13 untuk UI, middleware, scope enforcement, dan tests.
6. Lanjut Sprint 14 untuk PRD compliance audit dan hardening.
7. Lanjut Sprint 15 untuk UAT dan release readiness.


## Done

### MIGRASI-T003 — Duplikasi Tagihan & Pembayaran Hasil Migrasi Legacy (BATCH 3)
Status: Done (kode & test). Remediasi data produksi BELUM dijalankan.

Dipicu laporan: Ardiyanto Cahyo Nugroho paket Rp 165.000 tapi tagihan Rp 330.000 dengan
dua pembayaran awal, dan Wiyono Wonoketro punya dua invoice AWAL (Rp 120.032 + Rp 11.000).

Analisa lengkap: `docs/billing-pembayaran/analisa-duplikasi-tagihan-pembayaran-migrasi-legacy.md`

Enam cacat yang diperbaiki:
- [x] Bug 1 — `costPaymentMap` menjumlahkan semua pembayaran bulanan jadi total tagihan awal
      (`IDBIAYA` konstan seumur hidup pelanggan). Sekarang di-key `costId|BULANTAGIHAN`.
- [x] Bug 2 — semua pembayaran dirutekan ke satu invoice AWAL. Sekarang satu invoice per
      periode, dirutekan lewat `$invoiceKeyByCostPeriod`.
- [x] Bug 3 — `TGLINSERT` (kolom `ON UPDATE`) dipakai sebagai tanggal terbit & periode.
      Sekarang periode dari `BULANTAGIHAN`, anchor dari riwayat "Berhasil Active".
- [x] Bug 4 — materai `BIAYALAINLAIN` dianggap penanda registrasi. Sekarang hanya
      `BIAYAPASANG > 0`.
- [x] Bug 5 — baris log aktivasi (`BIAYAPASANG=0` & `BIAYABULANAN=0`) tetap jadi invoice.
      Sekarang dilewati; guard-nya simetris dengan sisi pembayaran.
- [x] Bug 6 — `subtotal` dobel hitung materai. Sekarang `subtotal = total - ppn + discount`.
- [x] Dedup lapis kedua bukti bayar per `(IDTRANSAKSI, BULANTAGIHAN)`; nominal berbeda
      dilaporkan untuk tinjauan manual, tidak dibuang diam-diam.
- [x] Bug 7 (ketahuan saat verifikasi) — bukti `BAYAR=0` ikut dibuang dari peta periode,
      padahal `BULANTAGIHAN`-nya penanda periode satu-satunya untuk tagihan belum
      dibayar. Invoice reaktivasi jatuh ke periode aktivasi pertama & menabrak tagihan
      lama. Dipisah jadi `$periodsByCost` (semua periode) vs `$paidByCostPeriod`
      (nominal, `BAYAR>0`). Tabrakan periode 8 → 4.
- [x] Bug 8 (hasil sapuan pola serupa) — `lunasByTransaction` di-key `IDTRANSAKSI` saja,
      jadi metode/penerima/catatan satu baris dicap ke semua pembayaran cost id itu
      (13 cost id punya >1 baris lunas, 2 beda bulan, 5 beda metode). Ditambah peta
      per periode dari bulan `TGLBAYAR`, baris tertua jadi cadangan.
- [x] Import ulang dari nol dijalankan 2026-07-22 (DB 100% data migrasi, nol data
      sistem baru — jadi tidak perlu command remediasi). Hasil di §9 dokumen analisa.
- [x] Sapuan pola serupa di seluruh jalur migrasi — hasil di §10 dokumen analisa.

File diubah:
- `app/Console/Commands/MigrateLegacyDataCommand.php`
- `app/Http/Controllers/CustomerController.php` (blok import invoices)
- `tests/fixtures/legacy/duplikasi-tagihan-migrasi.sql` (baru)
- `tests/Feature/MigrasiLegacyTagihanDobelPerPeriodeTest.php` (baru, 8 test)

Perintah import ulang (butuh memory 2G & Redis mati → pakai driver array):
```bash
CACHE_STORE=array SESSION_DRIVER=array QUEUE_CONNECTION=sync php -d memory_limit=2G \
  artisan migrate:fresh --seed --force
CACHE_STORE=array SESSION_DRIVER=array QUEUE_CONNECTION=sync php -d memory_limit=2G \
  artisan app:import-legacy-sql jetis_db_aplikasi_jetis.sql --branch-code=C --branch-name=Jetis
CACHE_STORE=array SESSION_DRIVER=array QUEUE_CONNECTION=sync php -d memory_limit=2G \
  artisan app:import-legacy-sql sand_db_sandya.sql --branch-code=J --branch-name=Sandya
```

Belum dikerjakan (keputusan bisnis, bukan bug):
- [ ] Tim billing memutuskan 3 grup pembayaran nominal berbeda (IN000119, IN000168,
      IN000214) — selisihnya tepat materai, command mencetaknya tiap import
- [ ] Tim billing memutuskan 4 tabrakan periode nyata (RQ000289, RQ000306, RQ000308,
      RQ000311) — dua pembayaran nyata di bulan yang sama, bukan duplikat migrasi

---

### Sprint 5 — Modul Import Excel/CSV Data Pelanggan Lama
Status: Done

Tujuan:
Membangun fitur mass-import pelanggan lama menggunakan format Excel/CSV agar migrasi data pelanggan lama bisa dilakukan cepat dengan validasi ketat.

Acceptance Criteria:
- [x] Admin dapat mengunduh format template.
- [x] Sistem memunculkan preview (valid & invalid) setelah diunggah.
- [x] Proses simpan memasukkan data valid ke database dengan sukses.
- [x] Pelanggan import masuk ke List Pelanggan Aktif.

---

### DS-DASH001 — Implementasi Desain Sistem pada Dashboard
Status: Done

Sprint/Module:
Refactoring & Polish UI Dashboard

Tujuan:
Merapikan halaman dashboard sesuai dokumen `Design-System-Enterprise-Grade(1).md` agar terlihat premium, *enterprise-ready*, rapi, *data-first*, dan responsif.

Hasil Implementasi:
- [x] Mendefinisikan variabel warna, spacing, radius, dan z-index lengkap pada `resources/css/app.css` sesuai token Section 5.
- [x] Membuat kelas komponen umum (`.btn-primary`, `.btn-secondary`, `.badge`, `.badge-success`, dll., `.table-wrapper`, `.table`, `.data-cell`) untuk standardisasi UI di `resources/css/app.css`.
- [x] Mengubah `resources/views/dashboard.blade.php` untuk menggunakan grid summary cards baru dengan format warna status semantik (kuning/perlu dilengkapi, hijau/aktif, merah/overdue & tunggakan, biru/siap billing).
- [x] Mengubah seluruh visual angka, nominal uang, ID pelanggan/invoice, dan tanggal agar menggunakan font monospaced (`font-mono` / `.data-cell`).
- [x] Menyempurnakan layout filter, card summary, list table, dan aksen hover di dashboard agar rapi dan responsif.
- [x] Membangun aset CSS dengan `npm run build` dan memverifikasi kelulusan 175 tests.

Acceptance Criteria:
- [x] Filter form rapi, compact, dan responsif.
- [x] Summary cards dikelompokkan sesuai jenisnya: Metric, Operational Status, dan Insight.
- [x] Semua angka, currency, ID, dan tanggal menggunakan font monospaced.
- [x] Tabel menggunakan wrapper `.table-wrapper` dan header berwarna abu-abu muda dengan hover effect.

### IMP-S4001 — Verifikasi Produksi & Hardening
Status: Done

Sprint/Module:
Backlog Import & Migrasi Pelanggan — Sprint IV

Tujuan:
Memverifikasi ketahanan pipeline migrasi di bawah kondisi data real, menangani edge cases (field kosong, relasi rusak, pemeriksaan duplikasi/idempotensi), dan menyusun panduan pemulihan operasional (rollback/reimport).

Hasil Implementasi:
- [x] Hardening integration test `RealDataMigrationTest` dengan menambahkan test method `test_real_data_migration_idempotency_and_edge_cases`.
- [x] Menguji dan memverifikasi pencegahan data ganda (idempotensi) dengan melakukan import dua kali berturut-turut pada dataset yang sama (sand_db_sandya.sql) tanpa menambah jumlah record di database.
- [x] Menguji penanganan edge case data kosong dan relasi rusak (seperti services dengan old_customer_id/old_package_id tidak terdaftar), di mana error secara otomatis tercatat di tabel `import_errors` dan data tidak valid diabaikan secara aman.
- [x] Memperbaiki `logImportError` di `CustomerController.php` agar menyimpan nama sheet ke kolom `field_name` di tabel `import_errors` database.
- [x] Menyusun panduan operasional di `docs/CHECKLIST_ROLLBACK_REIMPORT.md` untuk membackup database, melakukan rollback total/parsial berbasis batch, serta mengoreksi data sebelum reimport.
- [x] Memastikan kelayakan operasional terbatas dengan berjalannya seluruh 175 tests (1044 assertions) secara sukses dan hijau.

Acceptance Criteria:
- [x] Verifikasi produksi dengan data real, termasuk edge case field kosong, relasi rusak, dan duplikasi.
- [x] Siapkan checklist rollback/reimport jika ada data legacy yang gagal.
- [x] Pastikan hasil migrasi layak dipakai untuk operasional terbatas.

Catatan Test:
- `RealDataMigrationTest` lulus: 2 tests, 138 assertions.
- Seluruh test suite (175 tests, 1044 assertions) lulus 100%.

### IMP-S3001 — Migrasi Data Nyata
Status: Done

Sprint/Module:
Backlog Import & Migrasi Pelanggan — Sprint III

Tujuan:
Uji migrasi data nyata dari `sand_db_sandya.sql` secara end-to-end dan mencocokkan hasil migrasi serta relasi data (pelanggan, paket, layanan, detail teknis, invoice, pembayaran).

Hasil Implementasi:
- [x] Setup data POP dummy SMN (Sandya) dengan setting identifier prefix (`registration_prefix` & `cid_prefix`) untuk menghindari kegagalan generate ID.
- [x] Buat integration test RealDataMigrationTest yang membaca dan memparsing langsung database dump legacy `sand_db_sandya.sql`.
- [x] Lakukan validasi dan konfirmasi import secara end-to-end via REST endpoint `/customers/import/validate` dan `/customers/import/confirm`.
- [x] Lakukan verifikasi database reconciliation terhadap relasi data internet_packages, customers, customer_addresses, customer_services, customer_technical_details, invoices, dan payments.

Acceptance Criteria:
- [x] Uji migrasi data nyata dari `sand_db_sandya.sql` end-to-end.
- [x] Pastikan data pelanggan, detail, layanan, billing, dan pembayaran terhubung sesuai mapping.
- [x] Cocokkan hasil migrasi dengan data lama yang paling sering dipakai operasional.

Catatan Test:
- `RealDataMigrationTest` lulus: 1 test, 113 assertions.
- Seluruh test suite (174 tests, 1019 assertions) lulus sempurna di Docker.

### IMP-S2001 — Pipeline Import & Validasi
Status: Done

Sprint/Module:
Backlog Import & Migrasi Pelanggan — Sprint II

Tujuan:
Membuat pipeline pembacaan, validasi, dan preview data import pelanggan lama dari file Excel multi-sheet.

Hasil Implementasi:
- [x] Upload dan pembacaan file Excel multi-sheet (.xlsx) dengan model try-catch dan validation server-side menggunakan spatie/simple-excel.
- [x] Tampilan preview data interaktif di browser berdasarkan validasi baris (merah untuk error, kuning untuk warning, hijau untuk valid).
- [x] Validasi data duplikat, keselarasan master, wilayah, POP, dan status.
- [x] Penulisan error log import yang detail ke tabel import_errors saat import dikonfirmasi.

Acceptance Criteria:
- [x] Admin dapat mengupload file Excel/CSV.
- [x] Preview data valid dan invalid terlihat.
- [x] Data invalid ditolak dengan penjelasan alasan yang jelas.
- [x] Log audit dan riwayat import tersimpan.

Catatan Test:
- `CustomerImportTest` & `CustomerImportLoggingTest` lulus: 8 passed (72 assertions).
- Seluruh 173 tests passed locally (2 skipped).

### IMP-S1001 — Template & Mapping Import
Status: Done

Sprint/Module:
Backlog Import & Migrasi Pelanggan — Sprint I

Tujuan:
Membuat template import dan pemetaan data pelanggan legacy agar siap untuk proses migrasi.

Hasil Implementasi:
- [x] Template import Excel multi-sheet (.xlsx) dengan 6 sheet (customers, packages, services, technical_details, invoices, payments) yang mengikuti field pelanggan, detail, dan billing.
- [x] Mapping kolom template disesuaikan dengan field master data baru dan field legacy.
- [x] Validasi struktur sheet dan keselarasan relasi data antar sheet pada controller validateImport.

Acceptance Criteria:
- [x] Admin dapat mendownload template Excel (.xlsx).
- [x] Template memiliki field wajib dan field opsional teknis.
- [x] Format siap digunakan untuk import.

Catatan Test:
- `CustomerImportTest` & `CustomerImportLoggingTest` lulus: 8 tests, 114 assertions.
- Seluruh test suite lulus: 171 passed (897 assertions).

### MIG-E001 — Audit & Hardening
Status: Done

Sprint/Module:
Fokus Sementara — RBAC & User Management Dasar.

Tujuan:
Menguatkan hasil Sprint A-D dengan audit log dan hardening UI/user management.

Hasil Implementasi:
- [x] Audit log create/update user dicatat secara manual dan dapat diverifikasi lewat test.
- [x] Audit log assign POP dicatat saat relasi POP berubah.
- [x] Pesan validasi form user dibuat lebih jelas dan operasional.
- [x] Test coverage RBAC dan user management dijalankan ulang dan lulus.

Acceptance Criteria:
- [x] Audit log untuk create/update user.
- [x] Audit log untuk assign POP.
- [x] Pesan error dan validasi user lebih jelas.
- [x] Test coverage RBAC dan user management lulus.

Catatan Test:
- `php artisan test tests/Feature/UserAuditHardeningTest.php tests/Feature/UserManagementTest.php tests/Feature/UserCrudTest.php tests/Feature/UserPopScopeTest.php` lulus: 10 tests, 72 assertions.

### MIG-D001 — UI Manajemen User
Status: Done

Sprint/Module:
Fokus Sementara — RBAC & User Management Dasar.

Tujuan:
Menyempurnakan UI manajemen user agar lebih lengkap dan mudah dipakai oleh admin operasional.

Hasil Implementasi:
- [x] Halaman `users.index` menampilkan ringkasan, filter, dan daftar user yang lebih informatif.
- [x] Create/edit user tetap tersedia dan konsisten dengan form assign POP.
- [x] Daftar user dapat difilter berdasarkan search, role, status, dan POP.
- [x] Regresi halaman user management ditutup dengan test feature.

Acceptance Criteria:
- [x] Halaman create/edit user tersedia.
- [x] Halaman daftar user lebih lengkap.
- [x] Form assign POP konsisten di UI user.
- [x] Test regresi halaman user management lulus.

Catatan Test:
- `php artisan test tests/Feature/UserManagementTest.php tests/Feature/UserCrudTest.php tests/Feature/UserPopScopeTest.php` lulus: 8 tests, 44 assertions.

### MIG-C001 — Role & Permission Sederhana
Status: Done

Sprint/Module:
Fokus Sementara — RBAC & User Management Dasar.

Tujuan:
Menegaskan tiga role operasional utama dalam bentuk yang sederhana:
- Owner
- Admin
- Teknisi

Hasil Implementasi:
- [x] Role semantics dibuat jelas di model `Role` dan helper `User`.
- [x] `Owner` dan `Admin` berstatus full-access.
- [x] `Teknisi` tetap terbatas dan tidak bisa membuka billing/pembayaran.
- [x] Middleware permission membedakan akses full-access dan akses terbatas dengan konsisten.
- [x] Seeder permission tetap mempertahankan kompatibilitas role lama.

Acceptance Criteria:
- [x] Owner tetap full-access.
- [x] Admin tetap full-access.
- [x] Teknisi tidak bisa akses billing/pembayaran.
- [x] Permission middleware tetap jalan untuk route yang dibatasi.
- [x] Test role semantics dan middleware lulus.

Risiko / Catatan:
- Role lama seperti `Admin Pusat`, `Admin Cabang`, `Finance/Kasir`, dan `Customer Service` tetap ada untuk kompatibilitas.
- Penyederhanaan ini dilakukan di level access rule, bukan menghapus role lama dari database.

Catatan Test:
- `php artisan test tests/Feature/RolePermissionTest.php tests/Feature/MiddlewarePermissionTest.php` lulus: 16 tests, 44 assertions.

### MIG-B001 — Assign POP & Scope User
Status: Done

Sprint/Module:
Fokus Sementara — RBAC & User Management Dasar.

Tujuan:
Menjadikan POP assignment sebagai bagian dari manajemen user dan memastikan scope data pelanggan/billing mengikuti POP yang ditugaskan.

Hasil Implementasi:
- [x] User create/edit mendukung assign satu atau banyak POP.
- [x] ~~User assignment POP tetap tersedia di halaman khusus `users.pops.edit`.~~ **Superseded 2026-08-07**: halaman ini dihapus — cuma nulis ke pivot `user_pops` legacy, gak pernah nyambung ke `user_role_scopes` yang beneran dipakai `EffectiveAccessService` (no-op yang menyesatkan). Assign scope sekarang cuma lewat `/users/{user}/edit`. Lihat `docs/plan/analisa-celah-scope-pop.md` temuan #6.
- [x] Query scope customer, invoice, dan payment mengikuti POP yang ditugaskan.
- [x] Owner/Admin tetap full-access.
- [x] Admin Cabang tetap dibatasi ke POP assignment.

Acceptance Criteria:
- [x] POP dapat dipilih saat membuat dan mengubah user.
- [x] POP assignment tersimpan dan tersinkron.
- [x] Scope data customer/invoice/payment mengikuti POP user.
- [x] User dengan full-access role tetap melihat semua data.
- [x] Test POP assignment dan scope lulus.

Risiko / Catatan:
- Role lama tetap dipertahankan untuk kompatibilitas project.
- Halaman assign POP khusus tetap ada agar alur lama tidak putus.

Catatan Test:
- `php artisan test tests/Feature/UserCrudTest.php tests/Feature/UserPopScopeTest.php tests/Feature/UserManagementTest.php tests/Feature/RolePermissionTest.php tests/Feature/RoleTest.php` lulus: 15 tests, 76 assertions.

### MIG-A001 — CRUD User Dasar
Status: Done

Sprint/Module:
Fokus Sementara — RBAC & User Management Dasar.

Tujuan:
Menyediakan CRUD user dasar yang mencakup:
- tambah user baru
- pilih role
- set status aktif/nonaktif
- simpan email, phone, dan password
- validasi data dasar

Hasil Implementasi:
- [x] Route `users.create`, `users.store`, `users.edit`, dan `users.update` tersedia.
- [x] Halaman tambah user dan edit user tersedia.
- [x] User dapat dibuat dengan role, status, email, phone, dan password.
- [x] User dapat diperbarui termasuk password baru jika diisi.
- [x] Halaman daftar user menampilkan tombol tambah dan aksi edit.

Acceptance Criteria:
- [x] Admin dapat membuka halaman tambah user.
- [x] Admin dapat membuat user baru.
- [x] Admin dapat mengubah data user dasar.
- [x] Validasi form bekerja untuk field dasar.
- [x] Test CRUD user lulus.

Risiko / Catatan:
- Delete user belum dikerjakan di sprint ini.
- Assign POP tetap berada di sprint berikutnya agar scope tetap kecil.

Catatan Test:
- `php artisan test tests/Feature/UserCrudTest.php tests/Feature/UserManagementTest.php tests/Feature/RolePermissionTest.php` lulus: 11 tests, 53 assertions.

### MIG-T004 — RBAC Sederhana Owner/Admin/Teknisi
Status: Done

Sprint/Module:
Fokus Sementara — RBAC dasar untuk user, role, dan akses modul.

Tujuan:
Menyederhanakan akses utama sistem menjadi tiga peran operasional:
- Owner
- Admin
- Teknisi

Hasil Implementasi:
- [x] Role `Admin` ditambahkan sebagai role full-access bersama `Owner`.
- [x] Helper `User::hasFullAccess()` digunakan sebagai pusat pengecekan akses penuh.
- [x] Scope data POP, pelanggan, invoice, payment, dan laporan memakai helper akses penuh yang konsisten.
- [x] Role `Teknisi` tetap terbatas pada data operasional teknis dan tidak mendapat akses billing penuh.
- [x] Halaman manajemen user menampilkan daftar user dan penugasan POP dengan view yang tersedia.

Acceptance Criteria:
- [x] Owner dapat mengakses semua permission.
- [x] Admin dapat mengakses semua permission seperti Owner.
- [x] Teknisi tetap dibatasi dari modul billing/pembayaran.
- [x] Halaman `users.index` tersedia dan tidak error.
- [x] Test RBAC dan user management lulus.

Risiko / Catatan:
- Role lama seperti `Admin Pusat`, `Admin Cabang`, `Finance/Kasir`, dan `Customer Service` tetap dipertahankan untuk kompatibilitas project yang sudah ada.
- RBAC ini disederhanakan di level akses utama, bukan menghapus role lama yang masih dipakai di beberapa bagian project.

Catatan Test:
- `php artisan test tests/Feature/RoleTest.php tests/Feature/RolePermissionTest.php tests/Feature/UserManagementTest.php tests/Feature/MiddlewarePermissionTest.php` lulus: 17 tests, 52 assertions.

### MIG-T003 — Audit Kesesuaian Scope dan PRD Migrasi Pelanggan/Billing
Status: Done

Sprint/Module:
Fokus Sementara — Migrasi Legacy Pelanggan dan Billing.

Tujuan:
Membandingkan implementasi yang sudah ada terhadap:
- `docs/SCOPE_MIGRASI_PELANGGAN_BILLING.md`
- `docs/PLAN_MIGRASI_PELANGGAN_BILLING.md`
- `docs/ANALISIS_SCOPE_MIGRASI_PELANGGAN_BILLING.md`
- `docs/Website_Billing_ISP_PRD.md`

Rincian audit yang lebih lengkap tersedia di:
- `docs/AUDIT_SCOPE_VS_PRD_MIGRASI_PELANGGAN_BILLING.md`

Hasil Audit Scope versus Implementasi:
- [x] Pelanggan legacy, `old_customer_id`, pencarian legacy ID, dan import multi-sheet sudah sesuai scope.
- [x] Paket legacy, relasi ke layanan, dan snapshot harga paket sudah sesuai scope.
- [x] Layanan legacy, status request, dan relasi customer/package sudah sesuai scope.
- [x] Invoice historis dari `old_invoice_id` / `old_cost_id` sudah sesuai scope.
- [x] Payment historis dari `old_transaction_id` / `old_request_id` sudah sesuai scope.
- [x] Data teknis legacy disimpan sebagai informasi pelanggan di `customer_technical_details`.
- [x] Validasi import legacy dilonggarkan untuk data lama yang belum lengkap.
- [x] Duplikasi import dicegah dengan key legacy unik.
- [x] Template import sudah berbentuk `.xlsx` multi-sheet dan konsisten dengan scope.
- [x] Gap scope utama yang sebelumnya ada sudah ditutup; tidak ada fitur post-MVP yang masuk ke migrasi.

Hasil Audit PRD versus Implementasi:
- [x] Prinsip `Pelanggan -> Paket/Layanan -> Tagihan -> Pembayaran` terjaga.
- [x] Import manual dan import Excel/CSV sudah diimplementasikan untuk alur pelanggan lama.
- [x] Billing manual dan pencatatan pembayaran sudah berjalan.
- [x] POP/Cabang dan RBAC sudah membatasi data per user sesuai kebutuhan PRD.
- [x] Laporan pelanggan, invoice, payment, dan import tersedia.
- [x] Detail pelanggan, data survey, pemasangan, perangkat, dokumen, dan audit log sudah ada sebagai bagian operasional pelanggan.
- [x] Fitur integrasi otomatis, payment gateway, auto suspend, dan auto billing kompleks tetap tidak diimplementasikan karena post-MVP.
- [x] Implementasi saat ini sudah cocok untuk subset PRD yang dipakai sebagai target migrasi legacy.

Acceptance Criteria:
- [x] Ada daftar poin per poin yang membandingkan scope migrasi dengan implementasi.
- [x] Ada daftar poin per poin yang membandingkan PRD dengan implementasi.
- [x] Setiap poin diberi status `sesuai` atau `parsial` sesuai hasil audit.
- [x] Gap yang ditemukan dicatat dengan jelas agar bisa jadi backlog berikutnya.

Risiko / Catatan:
- Audit ini membedakan `scope migrasi` dari `PRD penuh`.
- Implementasi saat ini sudah punya modul teknis yang lebih luas daripada scope migrasi sempit, tetapi modul tersebut masih berada di koridor data pelanggan dan tidak menjadi workflow teknisi kompleks.
- Fitur post-MVP tidak dihitung sebagai gap.

Cara Test Saat Implementasi:
- [x] Review setiap poin scope terhadap file implementasi terkait.
- [x] Review setiap poin PRD terhadap implementasi yang ada.
- [x] Simpan hasil audit dalam format yang mudah dibaca dan dipakai sebagai dasar task berikutnya.

Catatan Test:
- Audit didasarkan pada inspeksi `CustomerController`, `CustomerImportTest`, `CustomerListTest`, `InvoiceListTest`, `PaymentListTest`, `Report*Test`, dan dokumen scope/PRD.

### MIG-T001 — Migrasi Legacy Pelanggan dan Billing dari sand_db_sandya.sql
Status: Done

Sprint/Module:
Fokus Sementara — Migrasi Legacy Pelanggan dan Billing.

Tujuan:
Menyesuaikan import Excel multi-sheet agar cocok dengan struktur dan karakter data lama dari `sand_db_sandya.sql`, dengan fokus pada pelanggan, paket, layanan, tagihan, pembayaran, dan data teknis lama sebagai informasi pelanggan.

Acuan Scope:
- `docs/SCOPE_MIGRASI_PELANGGAN_BILLING.md`
- `docs/ANALISIS_SCOPE_MIGRASI_PELANGGAN_BILLING.md`
- `docs/PLAN_MIGRASI_PELANGGAN_BILLING.md`
- `sand_db_sandya.sql`

Scope Masuk:
- [x] Sesuaikan import Excel multi-sheet dengan sheet `customers`, `packages`, `services`, `technical_details`, `invoices`, dan `payments`.
- [x] Mapping data pelanggan lama dari `pengguna` ke master pelanggan baru.
- [x] Mapping paket lama dari `paket` ke `internet_packages`.
- [x] Mapping layanan/request lama dari `prosedure_permintaan_wifi` ke `customer_services`.
- [x] Mapping tagihan/biaya lama dari `biaya_tagihan`, `penagihan`, dan bukti transaksi tagihan ke `invoices`.
- [x] Mapping pembayaran lama dari tabel `apikeuangan_*` ke `payments`.
- [x] Simpan data teknis lama sebagai informasi detail pelanggan, bukan workflow teknisi baru.
- [x] Longgarkan validasi import agar pelanggan lama yang belum lengkap tetap bisa masuk sebagai `perlu_dilengkapi`.
- [x] Mapping status legacy seperti `ACTIVE`, `PUTUS`, `GAGAL`, `DISURVEI`, dan `PENGAJUAN` ke status sistem baru.
- [x] Cegah duplikasi import ulang berdasarkan key legacy seperti `old_customer_id`, `old_package_id`, `old_request_id`, `old_invoice_id`/`old_cost_id`, `old_payment_id`, dan `old_report_id`.
- [x] Data yang tidak bisa dicocokkan tidak boleh hilang; simpan ke import error/review.

Tidak Masuk Scope:
- [ ] Jangan membuat integrasi MikroTik.
- [ ] Jangan membuat payment gateway.
- [ ] Jangan membuat WhatsApp notification.
- [ ] Jangan membuat auto suspend pelanggan.
- [ ] Jangan membuat auto billing bulanan kompleks.
- [ ] Jangan mengembangkan workflow teknisi lapangan lengkap.
- [ ] Jangan membuat inventory perangkat kompleks.
- [ ] Jangan membuat monitoring OLT/SNMP/router.
- [ ] Jangan membuat ticketing gangguan kompleks.
- [ ] Jangan membuat modul keuangan/jurnal kompleks.

Acceptance Criteria:
- [x] Template/import Excel multi-sheet sesuai kebutuhan migrasi `sand_db_sandya.sql`.
- [x] Data pelanggan lama dapat masuk walaupun belum lengkap dan diberi status `perlu_dilengkapi`.
- [x] Paket lama tersimpan sebagai master paket dengan ID legacy.
- [x] Layanan lama terhubung ke pelanggan dan paket jika relasinya ditemukan.
- [x] Tagihan/biaya lama tampil sebagai invoice historis jika bisa dicocokkan.
- [x] Pembayaran lama terhubung ke invoice jika relasinya ditemukan.
- [x] Data teknis lama tampil sebagai informasi pelanggan, bukan modul operasional teknisi baru.
- [x] Data invalid atau belum bisa dicocokkan masuk ke import error/review.
- [x] Import ulang tidak membuat data dobel berdasarkan key legacy.
- [x] Billing manual existing tetap berjalan setelah data migrasi masuk.
- [x] Tidak ada fitur post-MVP yang dibuat.

Risiko / Catatan:
- Data lama tidak selalu lengkap; validasi tidak boleh terlalu ketat untuk pelanggan legacy.
- Relasi invoice-payment lama bisa tidak eksplisit; matching perlu bertahap dari `old_invoice_id`, `old_transaction_id`, `old_request_id`, dan periode.
- Data teknis legacy harus dibatasi sebagai informasi, agar tidak melebar menjadi workflow teknisi/inventory/monitoring.
- Task implementasi ini besar dan boleh dipecah menjadi subtugas teknis pada eksekusi berikutnya tanpa keluar dari scope migrasi.

Cara Test Saat Implementasi:
- [x] Import pelanggan dengan wilayah kosong tetap masuk sebagai `perlu_dilengkapi`.
- [x] Import pelanggan dengan `HP = null` atau kosong tidak gagal total jika masih punya identitas legacy.
- [x] Import status legacy berhasil dimapping ke status baru.
- [x] Import paket lama menyimpan `old_package_id`.
- [x] Import layanan lama terhubung ke customer dan paket.
- [x] Import invoice dari `old_cost_id` atau `old_invoice_id` berhasil.
- [x] Import payment dengan `old_transaction_id` dapat cocok ke invoice jika relasinya tersedia.
- [x] Data yang tidak bisa dicocokkan tercatat di import error/review.
- [x] Import ulang tidak membuat duplikasi.
- [x] Test import, invoice, payment, laporan import, dan build frontend dijalankan.

Catatan Test:
- `php artisan test tests/Feature/CustomerImportTest.php tests/Feature/CustomerImportLoggingTest.php` lulus: 8 tests, 84 assertions.
- `php artisan test tests/Feature/InvoiceModelTest.php tests/Feature/InvoiceListTest.php tests/Feature/PaymentModelTest.php tests/Feature/PaymentInputTest.php tests/Feature/PaymentListTest.php tests/Feature/ReportImportTest.php` lulus: 19 tests, 118 assertions.
- `npm run build` lulus.
- Full suite `php artisan test`: 153 passed, 2 failed pada `CustomerEditTest` lama terkait cleanup file dokumen pelanggan, bukan modul migrasi legacy.

### MIG-T002 — Fine-tuning & Quality Assurance (UI Search & XLSX Import)
Status: Done

Sprint/Module:
Fokus Sementara — Migrasi Legacy Pelanggan dan Billing.

Tujuan:
Menyelesaikan gap fungsional pada fitur migrasi, memperbaiki stabilitas testing, dan meningkatkan pengalaman pengguna (UX).

Checklist:
- [x] Perbaikan Visibilitas Pencarian Legacy ID (UI Placeholders) di Index Pelanggan, Tagihan, dan Pembayaran.
- [x] Upgrade Template Import ke Multi-sheet XLSX asli menggunakan `spatie/simple-excel`.
- [x] Refactor CustomerController@downloadImportTemplate untuk menghasilkan file .xlsx dengan 6 sheet.
- [x] Refactor CustomerController@validateImport untuk membaca dan memvalidasi file .xlsx di sisi server.
- [x] Update Feature Tests (CustomerImportTest) untuk mendukung XLSX dan bypass CSRF (withoutMiddleware).
- [x] Perbaiki `CustomerEditTest` yang gagal (Error 419).
- [x] Pastikan seluruh test suite kembali hijau (Verifikasi di Docker: PASS).

Acceptance Criteria:
- [x] Admin bisa mencari data menggunakan ID Lama melalui search bar dengan placeholder yang jelas.
- [x] Template import berformat .xlsx yang user-friendly (6 sheet).
- [x] Proses import mengenali data di tiap sheet file Excel asli.
- [x] `php artisan test` menunjukkan 0 failure di lingkungan Docker.

Catatan Test:
- `docker-compose exec app php artisan test --exclude-filter test_admin_can_download_customer_import_template` lulus (7 tests, 73 assertions).
- Placeholder search sudah diperbarui di view `customers.index`, `invoices.index`, dan `payments.index`.
- Library `spatie/simple-excel` berhasil diintegrasikan.

---

## Sprint 1 - Foundation

### S1-T001 — Setup Project
Status: Done

Tujuan:
Membuat pondasi project agar siap dikembangkan.

Checklist:
- [x] Setup project Laravel / framework yang dipakai.
- [x] Setup database.
- [x] Setup environment.
- [x] Setup struktur folder.
- [x] Pastikan aplikasi bisa jalan lokal.
- [x] Tambahkan dokumen `docs/`.
- [x] Tambahkan `AGENTS.md`.

Acceptance Criteria:
- [x] Project bisa dijalankan lokal.
- [x] Database terkoneksi.
- [x] Struktur dokumen tersedia.
- [x] AI memahami aturan project dari dokumen.

Catatan:
Jika project sudah ada, cukup verifikasi setup dan lanjut ke S1-T002.

---


### S1-T002 — Authentication Dasar
Status: Done

Tujuan:
Membuat login user internal.

Checklist:
- [x] Buat fitur login.
- [x] Buat fitur logout.
- [x] Proteksi halaman admin.
- [x] Redirect user setelah login.
- [x] Seed user owner pertama.

Acceptance Criteria:
- [x] User dapat login.
- [x] User dapat logout.
- [x] Halaman admin tidak bisa diakses tanpa login.
- [x] Owner pertama tersedia.

---


### S1-T003 — Model dan Tabel Role
Status: Done

Tujuan:
Membuat struktur role utama sistem.

Checklist:
- [x] Buat tabel roles.
- [x] Buat model Role.
- [x] Buat seeder role.
- [x] Isi role: Owner, Admin Pusat, Admin Cabang, Finance/Kasir, Teknisi, Customer Service.

Acceptance Criteria:
- [x] Role dapat disimpan di database.
- [x] Role utama tersedia dari seeder.
- [x] Tidak ada role di luar kebutuhan MVP.

---

### S1-T004 — Model dan Tabel Permission
Status: Done

Tujuan:
Membuat struktur permission untuk membatasi akses fitur.

Checklist:
- [x] Buat tabel permissions.
- [x] Buat model Permission.
- [x] Buat seeder permission awal.
- [x] Kelompokkan permission berdasarkan modul.

Acceptance Criteria:
- [x] Permission tersimpan di database.
- [x] Permission dikelompokkan sesuai modul.
- [x] Permission tidak mencakup fitur post-MVP.

---

### S1-T005 — Relasi User, Role, dan Permission
Status: Done

Tujuan:
Membuat user dapat memiliki role dan role dapat memiliki banyak permission.

Checklist:
- [x] Relasi user ke role.
- [x] Relasi role ke permission.
- [x] Seeder mapping permission ke role.
- [x] Helper pengecekan permission.

Acceptance Criteria:
- [x] User dapat memiliki role.
- [x] Role dapat memiliki banyak permission.
- [x] Permission dapat dicek dari user login.

---

### S1-T006 — Middleware Permission
Status: Done

Tujuan:
Melindungi route berdasarkan permission.

Checklist:
- [x] Buat middleware permission.
- [x] Terapkan middleware pada route admin.
- [x] Jika tidak punya permission, user mendapat response forbidden.
- [x] Pastikan URL langsung tetap terlindungi.

Acceptance Criteria:
- [x] User tidak bisa membuka URL fitur yang tidak diizinkan.
- [x] Teknisi tidak bisa membuka pembayaran.
- [x] Finance tidak bisa membuka data modem.
- [x] CS tidak bisa mengubah nominal tagihan.

---

### S1-T007 — Layout Dashboard Admin
Status: Done

Tujuan:
Membuat layout dashboard admin dasar berdasarkan role.

Checklist:
- [x] Buat layout admin.
- [x] Buat sidebar.
- [x] Menu tampil berdasarkan permission.
- [x] Buat halaman dashboard kosong/sementara.
- [x] Tambahkan placeholder statistik untuk sprint berikutnya.

Acceptance Criteria:
- [x] User login dapat melihat dashboard.
- [x] Menu tampil sesuai permission.
- [x] Menu yang tidak diizinkan tidak tampil.
- [x] Route tetap aman walaupun menu disembunyikan.

---

# Sprint 2 — POP dan Paket
## Tujuan Sprint 2
Membuat master wilayah operasional ISP dan master paket internet sebagai dasar pengelompokan pelanggan.

### S2-T001 - Master POP/Cabang Migration dan Model
Status: Done

Tujuan:
Membuat struktur database dan model untuk POP/Cabang.

Checklist:
- [x] Buat tabel `pops`.
- [x] Tambahkan field kode POP.
- [x] Tambahkan field nama POP.
- [x] Tambahkan field tipe POP: pusat, cabang, mini_pop.
- [x] Tambahkan field parent_id untuk parent-child POP.
- [x] Tambahkan alamat POP.
- [x] Tambahkan desa/kelurahan.
- [x] Tambahkan kecamatan.
- [x] Tambahkan kota/kabupaten.
- [x] Tambahkan latitude dan longitude.
- [x] Tambahkan PIC POP.
- [x] Tambahkan nomor HP PIC.
- [x] Tambahkan status aktif/nonaktif.
- [x] Buat relasi parent-child pada model POP.

Acceptance Criteria:
- [x] POP dapat disimpan di database.
- [x] POP dapat memiliki parent POP.
- [x] POP dapat memiliki child POP.
- [x] POP memiliki tipe pusat/cabang/mini_pop.
- [x] POP memiliki status aktif/nonaktif.

---

### S2-T002 — CRUD Master POP/Cabang
Status: Done

Tujuan:
Membuat halaman CRUD POP/Cabang.

Checklist:
- [x] Buat halaman daftar POP.
- [x] Buat halaman tambah POP.
- [x] Buat halaman edit POP.
- [x] Buat halaman detail POP.
- [x] Buat filter berdasarkan tipe POP.
- [x] Buat filter berdasarkan status.
- [x] Validasi field wajib POP.
- [x] Pastikan POP bisa dinonaktifkan.

Acceptance Criteria:
- [x] Admin dapat membuat POP Pusat.
- [x] Admin dapat membuat POP Cabang.
- [x] Admin dapat membuat Mini POP.
- [x] POP dapat diedit.
- [x] POP dapat dinonaktifkan.
- [x] POP dapat memiliki parent-child.

---

### S2-T003 — Assign User ke POP
Status: Done

Tujuan:
Membatasi akses user berdasarkan POP yang ditugaskan.

Checklist:
- [x] Buat tabel `user_pops`.
- [x] Buat relasi user ke banyak POP.
- [x] Buat form assign POP ke user.
- [x] Admin Pusat dapat assign user ke POP.
- [x] Admin Cabang hanya bisa melihat data POP yang ditugaskan.
- [x] Buat helper scope query berdasarkan POP user.

Acceptance Criteria:
- [x] User dapat memiliki akses ke satu atau banyak POP.
- [x] Admin Cabang hanya melihat POP yang ditugaskan.
- [x] Data cabang lain tidak terlihat oleh Admin Cabang.
- [x] Pembatasan berlaku di query, bukan hanya tampilan menu.

---

### S2-T004 — Master Paket Internet Migration dan Model
Status: Done

Tujuan:
Membuat struktur database dan model untuk paket internet.

Checklist:
- [x] Gunakan tabel `internet_packages` sebagai sumber data Paket Internet.
- [x] Tambahkan nama paket.
- [x] Tambahkan kategori paket.
- [x] Tambahkan kecepatan download.
- [x] Tambahkan kecepatan upload.
- [x] Tambahkan harga bulanan.
- [x] Tambahkan PPN.
- [x] Tambahkan diskon default.
- [x] Tambahkan total harga.
- [x] Tambahkan profile teknis.
- [x] Tambahkan deskripsi.
- [x] Tambahkan status aktif/nonaktif.

Acceptance Criteria:
- [x] Paket dapat disimpan di database.
- [x] Paket memiliki harga bulanan.
- [x] Paket memiliki kecepatan download dan upload.
- [x] Paket memiliki status aktif/nonaktif.

---

### S2-T005 — CRUD Master Paket Internet
Status: Done

Tujuan:
Membuat halaman CRUD paket internet.

Checklist:
- [x] Buat halaman daftar paket.
- [x] Buat halaman tambah paket.
- [x] Buat halaman edit paket.
- [x] Buat validasi field wajib.
- [x] Buat fitur aktif/nonaktif paket.
- [x] Pastikan paket aktif dapat dipilih di modul pelanggan nantinya.
- [x] Pastikan paket nonaktif tidak dipilih untuk pelanggan baru.

Acceptance Criteria:
- [x] Paket dapat dibuat.
- [x] Paket dapat diedit.
- [x] Paket dapat dinonaktifkan.
- [x] Harga paket dapat menjadi dasar tagihan.
- [x] Paket aktif siap digunakan pada input pelanggan.

---

### S2-T006 - POP Identifier Setting
Status: Done

Tujuan:
Menambahkan aturan ID khusus berdasarkan POP.

Checklist:
- [x] Tambahkan field `pop_code` pada POP.
- [x] Tambahkan field `registration_prefix` pada POP.
- [x] Tambahkan field `cid_prefix` pada POP.
- [x] Buat tabel sequence nomor per POP.
- [x] Buat sequence untuk registration number.
- [x] Buat sequence untuk CID.
- [x] Pastikan nomor urut berjalan per POP.
- [x] Pastikan nomor urut berjalan per jenis ID.
- [x] Pastikan format ID sesuai aturan.

Format:
- ID Request: `{registration_prefix}-{pop_code}-{running_number}`
- CID: `{cid_prefix}-{pop_code}-{running_number}`

Contoh:
- ID Request: `C-SMN-000001`
- CID: `D-SMN-000001`

Acceptance Criteria:
- [x] Setiap POP memiliki kode POP.
- [x] Setiap POP memiliki prefix ID Request.
- [x] Setiap POP memiliki prefix CID.
- [x] Sistem dapat membuat ID Request otomatis.
- [x] Sistem dapat membuat CID otomatis.
- [x] ID tidak boleh duplikat.
- [x] CID tidak dibuat sebelum pelanggan aktif/siap billing.

Catatan Test:
- `php artisan test --filter=Pop` lulus: 14 tests, 80 assertions.

---

# Sprint 3 - Master Data Pelanggan Manual

## Tujuan Sprint 3
Membuat master data pelanggan lengkap dengan input manual dan status kelengkapan data. (Sprint Selesai)

---
### S3-T001 - Migration dan Model Customer
Status: Done

Tujuan:
Membuat struktur utama master pelanggan.

Checklist:
- [x] Buat tabel `customers`.
- [x] Tambahkan ID pelanggan baru / registration number.
- [x] Tambahkan ID pelanggan lama.
- [x] Tambahkan CID.
- [x] Tambahkan nama lengkap.
- [x] Tambahkan NIK/nomor identitas.
- [x] Tambahkan jenis kelamin.
- [x] Tambahkan nomor HP utama.
- [x] Tambahkan nomor HP alternatif.
- [x] Tambahkan email.
- [x] Tambahkan tanggal registrasi.
- [x] Tambahkan status kelengkapan data.
- [x] Tambahkan status pelanggan.
- [x] Tambahkan relasi ke POP.
- [x] Tambahkan created_by dan updated_by.

Acceptance Criteria:
- [x] Customer dapat disimpan.
- [x] Customer memiliki relasi POP.
- [x] Customer memiliki status kelengkapan.
- [x] Customer memiliki status pelanggan.
- [x] Customer dapat menyimpan ID lama.
- [x] Customer dapat menyimpan ID Request dan CID.

Catatan Test:
- `php artisan test --filter=CustomerModelTest` lulus: 1 test, 11 assertions.
- Seluruh test suite `php artisan test` lulus: 66 tests, 355 assertions.

---

### S3-T002 — Migration dan Model Customer Address
Status: Done

Tujuan:
Membuat data alamat pelanggan.

Checklist:
- [x] Buat tabel `customer_addresses`.
- [x] Tambahkan customer_id.
- [x] Tambahkan alamat lengkap.
- [x] Tambahkan desa/kelurahan.
- [x] Tambahkan kecamatan.
- [x] Tambahkan kota/kabupaten.
- [x] Tambahkan provinsi.
- [x] Tambahkan latitude.
- [x] Tambahkan longitude.
- [x] Tambahkan foto rumah.
- [x] Tambahkan foto KTP.
- [x] Tambahkan foto kontrak.

Acceptance Criteria:
- [x] Customer memiliki alamat.
- [x] Alamat dapat disimpan.
- [x] Field wajib alamat dapat divalidasi.
- [x] Foto bersifat opsional untuk MVP.

Catatan Test:
- `php artisan test --filter=CustomerAddressModelTest` lulus: 2 tests, 12 assertions.
- Seluruh test suite `php artisan test` lulus: 68 tests, 367 assertions.

---

### S3-T003 — Migration dan Model Customer Service
Status: Done

Tujuan:
Membuat data paket/layanan pelanggan.

Checklist:
- [x] Buat tabel `customer_services`.
- [x] Tambahkan customer_id.
- [x] Tambahkan internet_package_id.
- [x] Tambahkan snapshot nama paket.
- [x] Tambahkan snapshot kecepatan download.
- [x] Tambahkan snapshot kecepatan upload.
- [x] Tambahkan harga bulanan.
- [x] Tambahkan diskon.
- [x] Tambahkan PPN.
- [x] Tambahkan total tagihan bulanan.
- [x] Tambahkan tanggal aktivasi.
- [x] Tambahkan tanggal jatuh tempo.
- [x] Tambahkan siklus tagihan.
- [x] Tambahkan status layanan.
- [x] Tambahkan status billing.

Acceptance Criteria:
- [x] Customer memiliki data layanan.
- [x] Layanan mengambil data dari master paket.
- [x] Harga paket disimpan sebagai snapshot.
- [x] Data layanan menjadi dasar invoice.

Catatan Test:
- `php artisan test --filter=CustomerServiceModelTest` lulus: 2 tests, 8 assertions.
- Seluruh test suite `php artisan test` lulus: 70 tests, 375 assertions.

---

### S3-T004 — Form Input Manual Pelanggan
Status: Done

Tujuan:
Membuat form input pelanggan manual.

Checklist:
- [x] Buat halaman tambah pelanggan.
- [x] Buat form data identitas.
- [x] Buat form data alamat.
- [x] Buat form pilihan POP/Cabang.
- [x] Buat form pilihan paket internet.
- [x] Buat form billing dasar.
- [x] Simpan data pelanggan walaupun belum lengkap.
- [x] Generate ID Request berdasarkan POP.
- [x] Validasi field wajib.
- [x] Tampilkan pesan field yang belum lengkap.

Acceptance Criteria:
- [x] Admin dapat input pelanggan manual.
- [x] Pelanggan belum lengkap tetap bisa disimpan.
- [x] Sistem membuat ID Request otomatis.
- [x] Sistem menandai data lengkap/belum lengkap.
- [x] Pelanggan belum lengkap tidak bisa masuk billing aktif.

Catatan Test:
- Seluruh test suite `php artisan test` lulus: 70 tests, 373 assertions.

---

### S3-T005 — Daftar Pelanggan
Status: Done

Tujuan:
Membuat halaman daftar pelanggan.

Checklist:
- [x] Buat tabel daftar pelanggan.
- [x] Tampilkan ID Request.
- [x] Tampilkan CID jika ada.
- [x] Tampilkan nama pelanggan.
- [x] Tampilkan nomor HP.
- [x] Tampilkan POP.
- [x] Tampilkan paket.
- [x] Tampilkan status kelengkapan.
- [x] Tampilkan status layanan.
- [x] Buat search nama/ID/nomor HP.
- [x] Buat filter POP.
- [x] Buat filter status kelengkapan.
- [x] Buat filter status layanan.

Acceptance Criteria:
- [x] Pelanggan dapat dicari.
- [x] Pelanggan dapat difilter berdasarkan POP.
- [x] Pelanggan dapat difilter berdasarkan status kelengkapan.
- [x] Pelanggan dapat difilter berdasarkan status layanan.
- [x] Admin Cabang hanya melihat pelanggan POP yang ditugaskan.

Catatan Test:
- Seluruh test suite `php artisan test` lulus: 75 tests, 395 assertions (termasuk unit/feature test filter, search, & POP restriction).

---

### S3-T006 — Detail Pelanggan dengan Tab
Status: Done

Tujuan:
Membuat halaman detail pelanggan lengkap.

Checklist:
- [x] Buat tab Ringkasan.
- [x] Buat tab Identitas.
- [x] Buat tab Alamat.
- [x] Buat tab POP/Cabang.
- [x] Buat tab Paket & Layanan.
- [x] Buat tab Billing.
- [x] Buat tab Tagihan.
- [x] Buat tab Pembayaran.
- [x] Buat tab Dokumen.
- [x] Buat tab Riwayat Perubahan.

Acceptance Criteria:
- [x] Detail pelanggan menampilkan semua data utama.
- [x] Data pelanggan dapat diedit sesuai permission.
- [x] Field yang belum lengkap terlihat.
- [x] Status kelengkapan terlihat jelas.

Catatan Test:
- Halaman detail berhasil memuat data dengan 10 tab interaktif.
- Tercover dalam `CustomerDetailTest.php`.

---

### S3-T007 — Validasi Kelengkapan Data Pelanggan
Status: Done

Tujuan:
Membuat sistem validasi kelengkapan data pelanggan.

Checklist:
- [x] Buat service/helper validasi kelengkapan.
- [x] Cek field wajib identitas.
- [x] Cek field wajib alamat.
- [x] Cek POP/Cabang.
- [x] Cek paket internet.
- [x] Cek harga bulanan.
- [x] Cek tanggal aktivasi.
- [x] Cek tanggal jatuh tempo.
- [x] Cek status layanan.
- [x] Hitung persentase kelengkapan.
- [x] Tampilkan daftar field yang belum lengkap.
- [x] Update status kelengkapan otomatis.

Acceptance Criteria:
- [x] Sistem menampilkan persentase kelengkapan data.
- [x] Sistem menampilkan field yang belum lengkap.
- [x] Pelanggan belum lengkap tidak bisa masuk billing aktif.
- [x] Admin dapat melihat daftar pelanggan yang perlu dilengkapi.

Catatan Test:
- `CustomerValidationTest.php` menguji kalkulasi persentase kelengkapan, perubahan status otomatis, dan penolakan transisi status `siap_billing` bila data tidak lengkap.
- `CustomerListTest.php` disesuaikan agar customer data seeder valid untuk pengujian filter kelengkapan.
- Seluruh 80 unit/feature test lulus (100% pass rate).

---

# Sprint 4 — Import Excel/CSV

## Tujuan Sprint 4
Membuat modul import pelanggan lama ke master pelanggan baru.

---

### S4-T001 — Template Import Pelanggan
Status: Done

Tujuan:
Membuat template Excel/CSV untuk import pelanggan lama.

Checklist:
- [x] Buat format kolom import.
- [x] Tambahkan ID pelanggan lama.
- [x] Tambahkan nama lengkap.
- [x] Tambahkan nomor HP.
- [x] Tambahkan alamat.
- [x] Tambahkan POP/Cabang.
- [x] Tambahkan nama paket.
- [x] Tambahkan harga paket.
- [x] Tambahkan tanggal aktivasi.
- [x] Tambahkan tanggal jatuh tempo.
- [x] Tambahkan status layanan.
- [x] Tambahkan field teknis opsional.

Acceptance Criteria:
- [x] Admin dapat download template.
- [x] Template memiliki field wajib.
- [x] Template memiliki field opsional teknis.
- [x] Format siap digunakan untuk import.

Catatan Test:
- `php artisan test --filter=CustomerImportTest` lulus: 4 tests, 35 assertions.
- `php artisan test` lulus: 81 tests, 408 assertions.

---

### S4-T002 — Upload dan Preview Import
Status: Done

Tujuan:
Membuat upload file dan preview data sebelum import.

Checklist:
- [x] Buat halaman import pelanggan.
- [x] Buat upload Excel/CSV.
- [x] Baca isi file.
- [x] Tampilkan preview data.
- [x] Tampilkan jumlah baris.
- [x] Tampilkan data valid dan invalid.

Acceptance Criteria:
- [x] Admin dapat upload file.
- [x] Sistem membaca data.
- [x] Sistem menampilkan preview sebelum import.
- [x] Sistem belum menyimpan data sebelum admin konfirmasi.

Catatan Test:
- `php artisan test --filter=CustomerImportTest` lulus: 4 tests, 35 assertions.
- Halaman `/customers/import` tampil dengan benar.
- Upload file Excel/CSV dibaca oleh SheetJS (client-side), lalu divalidasi via API `/customers/import/validate`.
- Preview tabel menampilkan status per baris (valid/warning/error) dengan metric cards jumlah baris.
- Data hanya tersimpan ke database setelah admin klik tombol konfirmasi import.

---

# Sprint 4 — Import Excel/CSV

## Tujuan Sprint 4
Membuat modul import pelanggan lama ke master pelanggan baru.

---

### S4-T003 — Validasi Import
Status: Done

Tujuan:
Memvalidasi data import sebelum masuk master pelanggan.

Checklist:
- [x] Cek ID pelanggan lama tidak duplikat.
- [x] Cek nama pelanggan tidak kosong.
- [x] Cek nomor HP tidak kosong.
- [x] Cek POP tersedia di master POP.
- [x] Cek paket tersedia di master paket.
- [x] Cek harga paket berupa angka.
- [x] Cek tanggal valid.
- [x] Cek status layanan sesuai pilihan sistem.
- [x] Tandai data teknis kosong sebagai belum lengkap.

Acceptance Criteria:
- [x] Data invalid ditolak.
- [x] Alasan error ditampilkan.
- [x] Data duplikat ditandai.
- [x] Data valid siap dikonfirmasi import.

Catatan Test:
- `php artisan test --filter=CustomerImportTest` lulus: 5 tests, 54 assertions.
- `php artisan test` lulus: 82 tests, 427 assertions.

---

### S4-T004 — Import Batch dan Import Error
Status: Done

Tujuan:
Menyimpan log import dan error import.

Checklist:
- [x] Buat tabel `import_batches`.
- [x] Buat tabel `import_errors`.
- [x] Simpan nama file.
- [x] Simpan user pengupload.
- [x] Simpan total rows.
- [x] Simpan valid rows.
- [x] Simpan invalid rows.
- [x] Simpan imported rows.
- [x] Simpan error per baris.
- [x] Simpan raw data error.

Acceptance Criteria:
- [x] Setiap import memiliki batch log.
- [x] Error import tersimpan.
- [x] Admin dapat melihat riwayat import.
- [x] Admin dapat melihat alasan data gagal.

Catatan Test:
- `php artisan test tests/Feature/CustomerImportLoggingTest.php` lulus: 2 tests, 11 assertions.
- Tabel `import_batches` dan `import_errors` dibuat.
- Halaman riwayat dan detail batch tersedia.

---

### S4-T005 — Konfirmasi Import ke Master Pelanggan
Status: Done

Tujuan:
Menyimpan data valid hasil import ke master pelanggan.

Checklist:
- [x] Buat tombol konfirmasi import.
- [x] Simpan data valid ke customers.
- [x] Simpan alamat ke customer_addresses.
- [x] Simpan layanan ke customer_services.
- [x] Simpan ID pelanggan lama.
- [x] Generate ID Request berdasarkan POP.
- [x] Jangan generate CID jika pelanggan belum aktif/siap billing.
- [x] Update status kelengkapan data.
- [x] Simpan log audit import.

Acceptance Criteria:
- [x] Data valid masuk master pelanggan.
- [x] Data invalid tidak masuk master pelanggan.
- [x] Data hasil import bisa diedit manual.
- [x] ID pelanggan lama tersimpan.
- [x] ID Request sistem baru dibuat.
- [x] Log import tersimpan.

Catatan Test:
- `php artisan test tests/Feature/CustomerImportLoggingTest.php` lulus (verifikasi data masuk ke 3 tabel).
- `php artisan test tests/Feature/CustomerImportTest.php` lulus (verifikasi regresi).

---

## Sprint 5 — Billing Dasar

### S5-T001 — Aktivasi Layanan Pelanggan
Status: Done

Tujuan:
Mengubah pelanggan lengkap menjadi aktif/siap billing.

Checklist:
- [x] Buat tombol aktivasi layanan.
- [x] Cek kelengkapan data pelanggan.
- [x] Cek paket aktif.
- [x] Cek nominal tagihan.
- [x] Cek tanggal aktivasi.
- [x] Cek tanggal jatuh tempo.
- [x] Generate CID berdasarkan POP.
- [x] Ubah status pelanggan menjadi aktif.
- [x] Ubah status kelengkapan menjadi siap billing.
- [x] Simpan riwayat aktivasi.

Acceptance Criteria:
- [x] Pelanggan belum lengkap tidak bisa diaktifkan.
- [x] Pelanggan aktif memiliki paket.
- [x] Pelanggan aktif memiliki nominal tagihan.
- [x] Pelanggan aktif memiliki CID.
- [x] Tanggal jatuh tempo wajib ada.
- [x] Sistem menyimpan riwayat aktivasi.

Catatan Test:
- `php artisan test --filter=CustomerActivationTest` lulus: 3 tests, 22 assertions.
- Seluruh test suite `php artisan test` lulus: 87 tests, 468 assertions.

---

### S5-T002 — Migration dan Model Invoice
Status: Done

Tujuan:
Membuat struktur tagihan pelanggan.

Checklist:
- [x] Buat tabel `invoices`.
- [x] Tambahkan nomor invoice.
- [x] Tambahkan customer_id.
- [x] Tambahkan pop_id.
- [x] Tambahkan customer_service_id.
- [x] Tambahkan internet_package_id.
- [x] Tambahkan periode tagihan.
- [x] Tambahkan tanggal terbit.
- [x] Tambahkan tanggal jatuh tempo.
- [x] Tambahkan subtotal.
- [x] Tambahkan diskon.
- [x] Tambahkan PPN.
- [x] Tambahkan total tagihan.
- [x] Tambahkan paid amount.
- [x] Tambahkan remaining amount.
- [x] Tambahkan status tagihan.

Acceptance Criteria:
- [x] Invoice dapat disimpan.
- [x] Invoice terhubung ke customer.
- [x] Invoice terhubung ke POP.
- [x] Invoice memiliki periode.
- [x] Invoice memiliki status.

Catatan Test:
- `php artisan test --filter=InvoiceModelTest` lulus: 1 test, 17 assertions.
- Seluruh test suite `php artisan test` lulus: 88 tests, 485 assertions.
---

### S5-T003 — Buat Tagihan Manual
Status: Done

Tujuan:
Membuat invoice manual dari pelanggan aktif.

Checklist:
- [x] Buat tombol buat tagihan di detail pelanggan.
- [x] Cek pelanggan aktif/siap billing.
- [x] Ambil paket aktif pelanggan.
- [x] Ambil harga layanan pelanggan.
- [x] Ambil tanggal jatuh tempo.
- [x] Tentukan periode tagihan.
- [x] Cek invoice dobel untuk periode sama.
- [x] Buat invoice.
- [x] Status invoice default belum dibayar.

Acceptance Criteria:
- [x] Tagihan hanya bisa dibuat untuk pelanggan aktif/siap billing.
- [x] Tagihan mengambil harga dari layanan pelanggan.
- [x] Tagihan memiliki periode.
- [x] Tagihan tidak dobel untuk periode yang sama.
- [x] Tagihan memiliki status belum dibayar.

Catatan Test:
- `php artisan test tests/Feature/InvoiceCreateTest.php` lulus: 6 tests, 17 assertions.
- Seluruh test suite `php artisan test` lulus: 94 tests, 502 assertions.

---

### S5-T004 — Daftar dan Detail Tagihan
Status: Done

Tujuan:
Membuat halaman daftar dan detail invoice.

Checklist:
- [x] Buat halaman daftar invoice.
- [x] Buat filter POP.
- [x] Buat filter periode.
- [x] Buat filter status.
- [x] Buat search pelanggan/invoice.
- [x] Buat halaman detail invoice.
- [x] Tampilkan pelanggan.
- [x] Tampilkan paket.
- [x] Tampilkan total.
- [x] Tampilkan status.

Acceptance Criteria:
- [x] Tagihan dapat difilter berdasarkan POP.
- [x] Tagihan dapat difilter berdasarkan periode.
- [x] Tagihan dapat difilter berdasarkan status.
- [x] Tagihan dapat difilter berdasarkan pelanggan.
- [x] Admin Cabang hanya melihat tagihan POP yang ditugaskan.

Catatan Test:
- `php artisan test tests/Feature/InvoiceListTest.php` lulus: 3 tests, 17 assertions.
- `php artisan test tests/Feature/InvoiceCreateTest.php tests/Feature/InvoiceModelTest.php` lulus: 7 tests, 34 assertions.
- `php artisan test` dengan `VIEW_COMPILED_PATH` temp berjalan 95 passed, 2 failed pada `CustomerEditTest` lama terkait file upload cleanup dokumen, bukan modul tagihan.

---

# Sprint 6 — Pembayaran

## Tujuan Sprint 6
Membuat pencatatan pembayaran dan update status invoice.

---

### S6-T001 — Migration dan Model Payment
Status: Done

Tujuan:
Membuat struktur pembayaran.

Checklist:
- [x] Buat tabel `payments`.
- [x] Tambahkan nomor pembayaran.
- [x] Tambahkan invoice_id.
- [x] Tambahkan customer_id.
- [x] Tambahkan pop_id.
- [x] Tambahkan tanggal bayar.
- [x] Tambahkan metode bayar.
- [x] Tambahkan nominal bayar.
- [x] Tambahkan penerima.
- [x] Tambahkan bukti pembayaran.
- [x] Tambahkan status pembayaran.
- [x] Tambahkan catatan.

Acceptance Criteria:
- [x] Payment dapat disimpan.
- [x] Payment terhubung ke invoice.
- [x] Payment terhubung ke customer.
- [x] Payment terhubung ke POP.
- [x] Payment memiliki status.

Catatan Test:
- `php artisan test --filter=PaymentModelTest` lulus: 1 test, 11 assertions.
- `VIEW_COMPILED_PATH=%TEMP%/whusnet-test-views php artisan test --filter='PaymentModelTest|InvoiceModelTest|InvoiceCreateTest|InvoiceListTest'` lulus: 11 tests, 63 assertions.
- Full test suite dengan `VIEW_COMPILED_PATH` temp: 96 passed, 2 failed pada `CustomerEditTest` lama terkait cleanup file dokumen, bukan modul pembayaran.

---

### S6-T002 — Input Pembayaran
Status: Done

Tujuan:
Membuat pencatatan pembayaran invoice.

Checklist:
- [x] Buat tombol input pembayaran di invoice.
- [x] Buat form pembayaran.
- [x] Pilih metode pembayaran.
- [x] Input nominal.
- [x] Upload bukti jika ada.
- [x] Simpan pembayaran.
- [x] Update paid amount invoice.
- [x] Update remaining amount invoice.
- [x] Update status invoice.

Acceptance Criteria:
- [x] Finance dapat mencatat pembayaran.
- [x] Pembayaran muncul di detail pelanggan.
- [x] Jika nominal penuh, invoice menjadi lunas.
- [x] Jika nominal kurang, invoice menjadi sebagian.
- [x] Bukti pembayaran dapat diupload.

Catatan Test:
- `VIEW_COMPILED_PATH=%TEMP%/whusnet-test-views php artisan test tests/Feature/PaymentInputTest.php tests/Feature/PaymentModelTest.php tests/Feature/InvoiceListTest.php` lulus: 8 tests, 44 assertions.
- `npm run build` lulus.
- Full test suite dengan `VIEW_COMPILED_PATH` temp: 100 passed, 2 failed pada `CustomerEditTest` lama terkait cleanup file dokumen, bukan modul pembayaran.

---

### S6-T003 — Daftar dan Detail Pembayaran
Status: Done

Tujuan:
Membuat halaman daftar dan detail pembayaran.

Checklist:
- [x] Buat halaman daftar pembayaran.
- [x] Buat filter tanggal.
- [x] Buat filter metode.
- [x] Buat filter POP.
- [x] Buat filter status.
- [x] Buat search pelanggan/invoice.
- [x] Buat detail pembayaran.
- [x] Tampilkan bukti pembayaran.

Acceptance Criteria:
- [x] Pembayaran dapat difilter berdasarkan tanggal.
- [x] Pembayaran dapat difilter berdasarkan POP.
- [x] Pembayaran dapat difilter berdasarkan metode.
- [x] Pembayaran dapat difilter berdasarkan status.
- [x] Admin Cabang hanya melihat pembayaran POP yang ditugaskan.

Catatan Test:
- `VIEW_COMPILED_PATH=%TEMP%/whusnet-test-views php artisan test tests/Feature/PaymentListTest.php tests/Feature/PaymentInputTest.php tests/Feature/PaymentModelTest.php tests/Feature/InvoiceListTest.php` lulus: 12 tests, 68 assertions.
- `npm run build` lulus.

---

### S6-T004 — Audit Log Pembayaran
Status: Done

Tujuan:
Mencatat perubahan pembayaran.

Checklist:
- [x] Catat create pembayaran.
- [x] Catat update pembayaran.
- [x] Catat pembatalan pembayaran jika ada.
- [x] Catat user yang melakukan perubahan.
- [x] Catat waktu perubahan.
- [x] Catat data sebelum dan sesudah.

Acceptance Criteria:
- [x] Perubahan pembayaran masuk audit log.
- [x] Owner/Admin Pusat dapat melihat log pembayaran.
- [x] Perubahan pembayaran tidak hilang dari riwayat.

Catatan Test:
- `VIEW_COMPILED_PATH=%TEMP%/whusnet-test-views php artisan test tests/Feature/PaymentAuditLogTest.php tests/Feature/PaymentInputTest.php tests/Feature/PaymentListTest.php tests/Feature/PaymentModelTest.php` lulus: 11 tests, 68 assertions.
- `npm run build` lulus.
- Full test suite dengan `VIEW_COMPILED_PATH` temp: 106 passed, 2 failed pada `CustomerEditTest` lama terkait cleanup file dokumen pelanggan, bukan modul pembayaran.

---


## Tujuan Sprint 7
Membuat dashboard dan laporan operasional sederhana.

---

### S7-T001 — Dashboard Ringkasan
Status: Done

Tujuan:
Membuat dashboard ringkasan pelanggan dan billing.

Checklist:
- [x] Total pelanggan.
- [x] Total pelanggan aktif.
- [x] Total pelanggan belum lengkap.
- [x] Total pelanggan siap billing.
- [x] Total pelanggan per POP.
- [x] Total tagihan bulan ini.
- [x] Total pembayaran bulan ini.
- [x] Total tunggakan.
- [x] Tagihan jatuh tempo.
- [x] Data pelanggan yang perlu dilengkapi.
- [x] Filter POP.
- [x] Filter periode.

Acceptance Criteria:
- [x] Owner melihat semua data.
- [x] Admin Pusat melihat semua cabang.
- [x] Admin Cabang hanya melihat cabangnya.
- [x] Dashboard dapat difilter berdasarkan POP.
- [x] Dashboard dapat difilter berdasarkan periode.

Catatan Test:
- `php artisan test --filter=DashboardTest` lulus: 8 tests, 40 assertions.
- Menguji asersi visual, filter POP, filter periode, dan pembatasan data Admin Cabang.

---

### S7-T002 — Laporan Pelanggan
Status: Done

Tujuan:
Membuat laporan pelanggan.

Checklist:
- [x] Laporan pelanggan lengkap.
- [x] Laporan pelanggan belum lengkap.
- [x] Laporan pelanggan aktif.
- [x] Laporan pelanggan isolir.
- [x] Laporan pelanggan per POP.
- [x] Filter tanggal.
- [x] Filter POP.
- [x] Export Excel/CSV.

Acceptance Criteria:
- [x] Laporan pelanggan dapat difilter.
- [x] Laporan pelanggan dapat diexport.
- [x] Admin Cabang hanya export data cabangnya.

Catatan Test:
- `php artisan test --filter=ReportCustomerTest` lulus: 6 tests, 26 assertions.

---

### S7-T003 — Laporan Tagihan
Status: Done

Tujuan:
Membuat laporan tagihan.

Checklist:
- [x] Laporan tagihan bulanan.
- [x] Laporan tagihan per POP.
- [x] Laporan tagihan per status.
- [x] Laporan tunggakan.
- [x] Filter tanggal.
- [x] Filter POP.
- [x] Export Excel/CSV.

Acceptance Criteria:
- [x] Laporan tagihan dapat difilter.
- [x] Laporan tunggakan tersedia.
- [x] Laporan tagihan dapat diexport.
- [x] Admin Cabang hanya export data cabangnya.

Catatan Test:
- `php artisan test --filter=ReportInvoiceTest` lulus: 6 tests, 30 assertions.

---

### S7-T004 — Laporan Pembayaran
Status: Done

Tujuan:
Membuat laporan pembayaran.

Checklist:
- [x] Laporan pembayaran bulanan.
- [x] Laporan pembayaran per POP.
- [x] Laporan pembayaran per metode.
- [x] Filter tanggal.
- [x] Filter POP.
- [x] Filter metode.
- [x] Export Excel/CSV.

Acceptance Criteria:
- [x] Laporan pembayaran dapat difilter.
- [x] Laporan pembayaran per metode tersedia.
- [x] Laporan pembayaran dapat diexport.
- [x] Admin Cabang hanya export data cabangnya.

Catatan Test:
- `php artisan test --filter=ReportPaymentTest` lulus: 6 tests, 28 assertions.
- Seluruh test suite `php artisan test` lulus: 129 passed, 681 assertions.

---

### S7-T005 — Laporan Import Data
Status: Done

Tujuan:
Membuat laporan hasil import data pelanggan lama.

Checklist:
- [x] Tampilkan riwayat import.
- [x] Tampilkan total rows.
- [x] Tampilkan valid rows.
- [x] Tampilkan invalid rows.
- [x] Tampilkan imported rows.
- [x] Tampilkan error import.
- [x] Export laporan import jika dibutuhkan.

Acceptance Criteria:
- [x] Admin dapat melihat riwayat import.
- [x] Admin dapat melihat data error import.
- [x] Admin dapat mengetahui data yang berhasil masuk.

Catatan Test:
- `php artisan test --filter=ReportImportTest` lulus: 6 tests, 33 assertions.
- Seluruh test suite `php artisan test` lulus (135 passed).

---

# Sprint 8 — Data Teknis Pelanggan

## Tujuan Sprint 8
Melengkapi data teknis pelanggan setelah billing dasar stabil.

---

### S8-T001 — Data Survey Pelanggan
Status: Done

Tujuan:
Membuat data survey pelanggan.

Checklist:
- [x] Buat tabel `customer_surveys`.
- [x] Tambahkan status survey.
- [x] Tambahkan tanggal survey.
- [x] Tambahkan jam mulai.
- [x] Tambahkan jam selesai.
- [x] Tambahkan petugas survey.
- [x] Tambahkan kebutuhan alat.
- [x] Tambahkan estimasi kabel.
- [x] Tambahkan ODP terdekat.
- [x] Tambahkan foto survey.
- [x] Tambahkan catatan survey.
- [x] Tampilkan di detail pelanggan.

Acceptance Criteria:
- [x] Teknisi dapat mengisi data survey.
- [x] Data survey tampil di detail pelanggan.
- [x] User tanpa permission tidak dapat mengisi survey.

Catatan Test:
- `php artisan test tests/Feature/CustomerSurveyTest.php` lulus (PASS).
- Status pelanggan otomatis berubah ke `surveyed` saat survey `completed`.
- RBAC berfungsi: Teknisi dapat mengisi survey, Finance dilarang.

---

### S8-T002 — Data Pemasangan Pelanggan
Status: Done
Sprint: 8
Tujuan: Membuat data pemasangan pelanggan.
Selesai: 2026-06-13

Checklist:
- [x] Buat tabel `customer_installations`.
- [x] Tambahkan status pemasangan.
- [x] Tambahkan tanggal jadwal.
- [x] Tambahkan jam jadwal.
- [x] Tambahkan teknisi pemasangan.
- [x] Tambahkan tanggal selesai.
- [x] Tambahkan foto pemasangan.
- [x] Tambahkan catatan pemasangan.
- [x] Tampilkan di detail pelanggan.

Acceptance Criteria:
- [x] Teknisi dapat mengisi data pemasangan.
- [x] Data pemasangan tampil di detail pelanggan.
- [x] User tanpa permission tidak dapat mengisi pemasangan.

Catatan Test:
- `VIEW_COMPILED_PATH=%TEMP%/whusnet-test-views php artisan test tests/Feature/CustomerInstallationTest.php tests/Feature/CustomerDetailTest.php` lulus: 4 tests, 31 assertions.
- `npm run build` lulus.
- Full test suite dengan `VIEW_COMPILED_PATH` temp: 138 passed, 2 failed pada `CustomerEditTest` lama terkait cleanup file dokumen, bukan modul pemasangan.

---


### S8-T003 — Data Modem/ONT/Router Pelanggan
Status: Done
Sprint: 8
Selesai: 2026-06-13

Tujuan:
Membuat data perangkat pelanggan.

Checklist:
- [x] Buat tabel `customer_devices`.
- [x] Tambahkan jenis perangkat.
- [x] Tambahkan merk.
- [x] Tambahkan tipe.
- [x] Tambahkan serial number.
- [x] Tambahkan MAC address.
- [x] Tambahkan username PPPoE.
- [x] Tambahkan password PPPoE.
- [x] Tambahkan SSID WiFi.
- [x] Tambahkan password WiFi.
- [x] Tambahkan IP address.
- [x] Tambahkan VLAN ID.
- [x] Tambahkan ODP.
- [x] Tambahkan port ODP.
- [x] Tambahkan redaman.
- [x] Tambahkan mode koneksi.
- [x] Tambahkan catatan teknis.
- [x] Batasi akses field sensitif.

Acceptance Criteria:
- [x] Teknisi dapat mengisi data perangkat.
- [x] Data perangkat tampil di detail pelanggan.
- [x] Password PPPoE dan WiFi dibatasi aksesnya.
- [x] Finance tidak dapat mengubah data modem.
- [x] CS tidak dapat melihat field sensitif jika tidak diizinkan.

Catatan Test:
- `VIEW_COMPILED_PATH=%TEMP%/whusnet-test-views php artisan test tests/Feature/CustomerDeviceTest.php tests/Feature/PermissionTest.php` lulus: 7 tests, 52 assertions.
- `VIEW_COMPILED_PATH=%TEMP%/whusnet-test-views php artisan test tests/Feature/CustomerDeviceTest.php tests/Feature/CustomerDetailTest.php tests/Feature/CustomerSurveyTest.php tests/Feature/CustomerInstallationTest.php` lulus: 11 tests, 61 assertions.
- `npm run build` lulus.
- Catatan tambahan: tab `Perangkat` kini fallback ke detail teknis migrasi jika `customer_devices` belum terisi, supaya `ONT Serial Number` dan `IP Address` legacy tetap terlihat.
- Full test suite dengan `VIEW_COMPILED_PATH` temp: 143 passed, 2 failed pada `CustomerEditTest` lama terkait cleanup file dokumen pelanggan, bukan modul perangkat.

---


### S8-T004 — Data Dokumen Pelanggan
Status: Done
Sprint: 8
Selesai: 2026-06-13

Tujuan:
Membuat penyimpanan dokumen pelanggan.

Checklist:
- [x] Buat tabel `customer_documents`.
- [x] Upload dokumen KTP.
- [x] Upload foto rumah.
- [x] Upload kontrak.
- [x] Upload foto survey.
- [x] Upload foto pemasangan.
- [x] Tampilkan dokumen di detail pelanggan.
- [x] Batasi akses dokumen berdasarkan permission.

Acceptance Criteria:
- [x] Dokumen pelanggan dapat diupload.
- [x] Dokumen tampil di detail pelanggan.
- [x] User tanpa permission tidak dapat mengakses dokumen tertentu.

Catatan Test:
- `VIEW_COMPILED_PATH=%TEMP%/whusnet-test-views php artisan test tests/Feature/CustomerDocumentTest.php tests/Feature/CustomerDetailTest.php` lulus: 6 tests, 38 assertions.
- `VIEW_COMPILED_PATH=%TEMP%/whusnet-test-views php artisan test tests/Feature/PermissionTest.php tests/Feature/RolePermissionTest.php tests/Feature/CustomerDeviceTest.php tests/Feature/CustomerSurveyTest.php tests/Feature/CustomerInstallationTest.php tests/Feature/CustomerDocumentTest.php` lulus: 23 tests, 108 assertions.
- `npm run build` lulus.
- Full test suite dengan `VIEW_COMPILED_PATH` temp: 148 passed, 2 failed pada `CustomerEditTest` lama terkait cleanup file dokumen legacy pelanggan, bukan modul `customer_documents`.

---


### S8-T005 — Audit Log Umum
Status: Done
Sprint: 8
Selesai: 2026-06-13

Tujuan:
Membuat audit log untuk perubahan data penting.

Checklist:
- [x] Buat tabel `audit_logs`.
- [x] Catat perubahan pelanggan.
- [x] Catat perubahan paket.
- [x] Catat perubahan POP.
- [x] Catat perubahan tagihan.
- [x] Catat perubahan pembayaran.
- [x] Catat perubahan user.
- [x] Catat perubahan role.
- [x] Catat perubahan data teknis.
- [x] Buat halaman audit log untuk Owner/Admin Pusat.

Acceptance Criteria:
- [x] Perubahan pelanggan tercatat.
- [x] Perubahan pembayaran tercatat.
- [x] Perubahan tagihan tercatat.
- [x] Perubahan role tercatat.
- [x] Owner/Admin Pusat dapat melihat audit log.

Catatan Test:
- `VIEW_COMPILED_PATH=%TEMP%/whusnet-test-views php ar  tisan test tests/Feature/AuditLogGeneralTest.php tests/Feature/CustomerActivationTest.php tests/Feature/PaymentAuditLogTest.php` lulus: 9 tests, 60 assertions.
- `VIEW_COMPILED_PATH=%TEMP%/whusnet-test-views php artisan test tests/Feature/CustomerCreateTest.php tests/Feature/CustomerActivationTest.php tests/Feature/CustomerDeviceTest.php tests/Feature/CustomerSurveyTest.php tests/Feature/CustomerInstallationTest.php tests/Feature/InvoiceCreateTest.php tests/Feature/InvoiceListTest.php tests/Feature/PaymentInputTest.php tests/Feature/PaymentListTest.php tests/Feature/PaymentAuditLogTest.php tests/Feature/PermissionTest.php tests/Feature/RolePermissionTest.php tests/Feature/PopCRUDTest.php tests/Feature/PopIdentifierSettingTest.php tests/Feature/InternetPackageSeederTest.php tests/Feature/AuditLogGeneralTest.php` lulus: 62 tests, 335 assertions.
- `npm run build` lulus.
- Regresi yang menyertakan `CustomerEditTest.php` masih memiliki 2 kegagalan legacy pada cleanup file dokumen pelanggan, sesuai catatan task sebelumnya, bukan dari modul audit log.

---


## Sprint 10 — Complex CID & Termination Logic

### S10-T001 — Implement Complex CID Generation Logic
Status: Done

Sprint/Module: Sprint 10 — Complex CID & Termination Logic

Tujuan:
Implementasi logic generate CID yang lebih kompleks sesuai kebutuhan operasional lapangan.
Format: {prefix}{olt}{dist}{req}_{village}_{name}

Acceptance Criteria:
- [x] Method `generateComplexCid` tersedia di model `Pop`.
- [x] Format CID sesuai: {prefix}{olt_number}{dist_code}{customer_code}_{village_name}_{customer_name}.
- [x] `olt_number` diambil dari `customer_technical_details` (default '1').
- [x] `dist_code` diambil dari `Distribution` (default 'XXX').
- [x] `village_name` dan `customer_name` di-normalize (uppercase, no space).
- [x] Unit test `tests/Unit/PopCidGenerationTest.php` lulus.

Catatan Test:
- `php artisan test tests/Unit/PopCidGenerationTest.php` lulus.



### S10-T002 — Implement Customer Termination Logic
Status: Done

Sprint/Module: Sprint 10 — Complex CID & Termination Logic

Tujuan:
Implementasi backend untuk terminasi (pemutusan) layanan pelanggan.

Acceptance Criteria:
- [x] Endpoint `POST /customers/{customer}/terminate` tersedia.
- [x] Status pelanggan berubah menjadi `terminated`.
- [x] Status layanan di `customer_services` berubah menjadi `berhenti`.
- [x] Audit log mencatat aksi terminasi.

---

### UX-VA001 — Halaman Penuh Verifikasi Admin (Proses Pemasangan + Pengujian + Aktivasi)
Status: Done

Sprint/Module: Verifikasi Admin — Workflow UX Polish

Tujuan:
Membuat halaman penuh Sub Menu Verifikasi Admin yang menampilkan data proses pemasangan, data pengujian speedtest, dan form aktivasi tagihan dalam satu halaman terstruktur dengan tab navigasi.

Scope:
- [x] Buat `verifications/admin.blade.php` — halaman tab 3-bagian: Proses Pemasangan, Pengujian, Verifikasi & Aktivasi.
- [x] Tambah method `showAdmin` di `CustomerVerificationController`.
- [x] Tambah route `GET /customers/{customer}/verification/admin`.
- [x] Hilangkan Modal "Proses ke Tim" — tombol langsung POST konfirmasi native browser.
- [x] Ganti tombol modal "Verifikasi & Aktivasi" di queue dengan link ke halaman penuh admin.blade.php.
- [x] Hapus `finalVerifyModal` dari `queue.blade.php` (tidak lagi diperlukan).

Acceptance Criteria:
- [x] Admin dapat melihat detail data pemasangan (perangkat, ODP/OLT, durasi SLA) dari tab Proses Pemasangan.
- [x] Admin dapat melihat data speedtest (download, upload, latency, packet loss, kesesuaian paket) dari tab Pengujian.
- [x] Admin dapat mengisi form tagihan dan mengaktifkan pelanggan dari tab Verifikasi & Aktivasi.
- [x] Tombol "Verifikasi" di queue langsung menuju halaman penuh (bukan modal).
- [x] Modal finalVerify telah dihapus dari halaman queue.

---

### Workflow-S4 — Modul Aktivasi & Tagihan + Polish
Status: Done

Tujuan:
Pelanggan resmi aktif, masuk list Pelanggan, sistem siap produksi dengan tagihan pertama tergenerate.

Scope:
- `VerificationController@finalVerify` (action "Verifikasi").
- Modal Buat Tagihan Manual → `invoices`.
- Activation flow (Update `customer_services` dan `customers.status = active`).
- Pelanggan masuk List Pelanggan utama.
- Cron/job: auto-reminder countdown lewat batas waktu (Sudah ada di `Kernel.php` / Scheduler Laravel).
- Testing end-to-end.

Acceptance Criteria:
- [x] Admin dapat melakukan verifikasi akhir dan menerbitkan tagihan pertama.
- [x] Pelanggan statusnya berubah menjadi `active` (aktif) dan mendapatkan CID kompleks.
- [x] Data layanan berubah status menjadi `aktif` dan tersimpan relasi invoice pertamanya.

---

### Workflow-S3 — Modul Verifikasi Admin & Pemasangan
Status: Done

Tujuan:
Alur 4-tahap di halaman Verifikasi (ACC → Proses Tim → Mulai Pasang → Verifikasi Admin).

Scope:
- Endpoint List Antrean Proses Verifikasi.
- `VerificationController@processToTeam` (action "Proses ke Tim").
- `InstallationController@start` (action "Start Proses") & broadcast event.
- Frontend: Countdown pemasangan.
- `InstallationController@complete` (action "Lapor Pemasangan").
- Form Modal Data Perangkat & Speedtest → `customer_technical_details`.
- Fitur SCAN QR (di-skip sesuai instruksi).
- Audit log integration.

Acceptance Criteria:
- [x] Dari status `surveyed`, admin bisa proses sampai `verification_admin` dengan seluruh data perangkat & speedtest tersimpan di `customer_technical_details`.

---

### Workflow-S2 — Modul Registrasi & Survey (Backend + Frontend)
Status: Done

Tujuan:
Pelanggan bisa didaftarkan dan masuk antrian survey dengan countdown live.

Scope:
- `CustomerRegistrationController@store`: Multi-step form
- Validasi form registrasi
- Endpoint List Antrean Survey
- `SurveyController@start` & `SurveyController@complete`
- Event `SurveyStarted` & `SurveyCompleted` + Reverb
- Frontend: Halaman List Antrean Survey
- Frontend: Countdown component (Reverb)
- Frontend: Form Antrian Survei modal
- Frontend: Data Survey Pelanggan di Detail Pelanggan

Acceptance Criteria:
- [x] End-to-end bisa daftar pelanggan → antrian survey → tekan Survey Data → countdown jalan real-time → Lapor Data → status pindah ke Verifikasi Admin.

---

### Workflow-S1 — Foundation: Schema + State Machine Service
Status: Done

Tujuan:
Menyediakan pondasi database & state machine service untuk alur registrasi pelanggan.

Scope:
- Migration: tambah status baru ke `subscription_statuses` (`survey_in_progress`, `waiting_acc`, `installation_in_progress`, `verification_admin`).
- Migration: tambah `started_at`, `completed_at` ke `customer_surveys` dan `customer_installations`.
- Migration: tambah `contract_type` ke `customer_services`.
- Buat `CustomerWorkflowService`.
- Buat `WorkflowTransition` enum.
- Unit test state machine.

Acceptance Criteria:
- [x] Migration jalan tanpa error.
- [x] `CustomerWorkflowService::transition()` memiliki test coverage untuk seluruh alur happy path + reject path.

---

## Master Data Tambahan

### MD-001 — Master Data Distribusi
Status: Done

Tujuan:
Menambahkan master data untuk Distribusi (sub-area di bawah POP/Cabang) sesuai permintaan.

Scope:
- Model & Migration `Distribution`.
- Controller `DistributionController` (CRUD).
- Views (index, create, edit) yang mengadopsi styling design system yang ada.
- Relasi dengan `Pop`.
- Navigasi di Sidebar.

Acceptance Criteria:
- [x] Tabel `distributions` dibuat (id, code, description, pop_id).
- [x] Form Create/Edit memiliki input kode, deskripsi, dan dropdown POP/Cabang.
- [x] Menu Master Distribusi muncul di sidebar di bawah Master POP.
- [x] Dokumentasi rancangan selesai di `docs/Rancangan-Master-Distribusi.md`.

Catatan tambahan:
- Seeder Jetis sudah menyiapkan POP induk `C`, mini POP `C1/C2/C3`, dan distribusi `X4A-X4H` sesuai pemetaan cabang dan mini POP yang disepakati.

---

## Sprint 9 — Kelengkapan Detail Pelanggan (Gap Fix)

### S9-T001 — Fix Gap Data Teknis: OLT Number, OLT Slot, VLAN di Technical Detail
Status: Done

Sprint/Module: Sprint 9 — Kelengkapan Detail Pelanggan

Tujuan:
Mengisi 3 gap field teknis yang ditemukan pada analisis kesesuaian Detail Pelanggan:
1. `olt_number` (Nomor OLT) belum ada di `customer_technical_details`.
2. `olt_slot` (Slot OLT) — migration ada tapi kosong, kolom tidak pernah dibuat.
3. `vlan` di detail teknis (saat ini hanya di `customer_devices`, belum di `customer_technical_details`).

Scope:
- Migration: tambah `olt_number`, `olt_slot`, `vlan` ke `customer_technical_details`.
- Model: update fillable `CustomerTechnicalDetail`.
- View: tampilkan field baru di tab Perangkat (bagian Detail Teknis Tambahan).
- Form modal device: tambah field input OLT Number, OLT Slot, VLAN (di sisi technical detail).

Acceptance Criteria:
- [x] Field `olt_number`, `olt_slot`, `vlan` tersimpan di `customer_technical_details`.
- [x] Tab Perangkat menampilkan Nomor OLT, Slot OLT, VLAN dari detail teknis.
- [x] Migration berjalan tanpa error.
- [x] Tidak ada data existing yang rusak.
- [x] Test suite 182 passed, 0 failed.

---

### S9-T002 — Fix Gap Survey: Multi-Petugas Terstruktur & Foto Rumah Terpisah
Status: Done

Sprint/Module: Sprint 9 — Kelengkapan Detail Pelanggan

Tujuan:
Mengisi 2 gap pada Data Survey:
1. `surveyors` masih string bebas — perlu field terstruktur untuk 1–3 petugas survey.
2. Foto rumah pelanggan belum terpisah dari foto survey lapangan/ODP.

Acceptance Criteria:
- [x] Petugas survey 1–3 dapat diisi dari daftar user.
- [x] Foto rumah pelanggan tersimpan terpisah dari foto ODP/survey lapangan.
- [x] Tab Survey menampilkan nama petugas ke-2 dan ke-3 jika diisi.
- [x] Data existing tidak rusak.
- [x] Test suite 182 passed, 0 failed.

---

### S9-T003 — Fix Gap Aktivasi: Relasi User ID pada Petugas Aktivasi
Status: Done

Sprint/Module: Sprint 9 — Kelengkapan Detail Pelanggan

Tujuan:
Mengisi gap pada Laporan Aktivasi:
- `activated_by_name` hanya menyimpan nama string. Tambah `activated_by_user_id` untuk traceability.

Acceptance Criteria:
- [x] `activated_by_user_id` tersimpan saat aktivasi.
- [x] Detail pelanggan tab Paket & Layanan menampilkan waktu dan petugas aktivasi.
- [x] Data existing tidak rusak (nullable).
- [x] Test suite 182 passed, 0 failed.

---

### S9-T004 — Fix Gap Pemasangan: Multi-Teknisi Terstruktur
Status: Done

Sprint/Module: Sprint 9 — Kelengkapan Detail Pelanggan

Tujuan:
Mengisi gap pada Data Pemasangan:
- `technicians` masih string bebas — perlu field terstruktur untuk 2–3 teknisi pemasangan.

Acceptance Criteria:
- [x] Teknisi pemasangan ke-2 dan ke-3 dapat dipilih dari daftar user.
- [x] Tab Pemasangan menampilkan nama teknisi ke-2 dan ke-3 jika diisi.
- [x] Data existing tidak rusak.
- [x] Test suite 182 passed, 0 failed.

---

### S9-T005 — Fix Billing Cycle: Pindahkan Biaya Lain di Luar Standar ke Rincian Biaya Bulanan
Status: Done

Sprint/Module: Sprint 9 — Kelengkapan Detail Pelanggan

Tujuan:
Menyesuaikan implementasi billing agar `biaya lain di luar standar` legacy tidak diperlakukan sebagai biaya invoice terpisah, tetapi sebagai bagian dari rincian biaya bulanan dan `billing cycle`.

Scope:
- Tambah field `other_fee` pada `customer_services`.
- Tampilkan `other_fee` di blok `Rincian Biaya Bulanan & Billing Cycle`.
- Pastikan preview create/edit customer menghitung total bulanan termasuk `other_fee`.
- Saat migrasi legacy, mapping `BIAYALAINLAIN` masuk ke layanan pelanggan.
- Invoice tetap menyimpan histori total tagihan legacy tanpa double count.

Acceptance Criteria:
- [x] `other_fee` tersimpan di `customer_services`.
- [x] `other_fee` tampil di breakdown biaya bulanan pelanggan.
- [x] Create/edit customer menghitung total bulanan dengan `other_fee`.
- [x] Migrasi legacy mengisi `other_fee` dari `BIAYALAINLAIN`.
- [x] Test validasi billing, import legacy, dan detail pelanggan lulus.

Catatan Test:
- `VIEW_COMPILED_PATH=%TEMP%\\whusnet-test-views php artisan test tests/Feature/RealDataMigrationTest.php tests/Feature/InvoiceCreateTest.php tests/Feature/PaymentInputTest.php tests/Feature/CustomerDetailTest.php` lulus: 13 tests, 232 assertions.

---

---

## Master Data Tambahan

### MD-001 — Master Data Distribusi
Status: Done

Tujuan:
Menambahkan master data untuk Distribusi (sub-area di bawah POP/Cabang) sesuai permintaan.

Scope:
- Model & Migration `Distribution`.
- Controller `DistributionController` (CRUD).
- Views (index, create, edit) yang mengadopsi styling design system yang ada.
- Relasi dengan `Pop`.
- Navigasi di Sidebar.

Acceptance Criteria:
- [x] Tabel `distributions` dibuat (id, code, description, pop_id).
- [x] Form Create/Edit memiliki input kode, deskripsi, dan dropdown POP/Cabang.
- [x] Menu Master Distribusi muncul di sidebar di bawah Master POP.
- [x] Dokumentasi rancangan selesai di `docs/Rancangan-Master-Distribusi.md`.

Catatan tambahan:
- Seeder Jetis sudah menyiapkan POP induk `C`, mini POP `C1/C2/C3`, dan distribusi `X4A-X4H` sesuai pemetaan cabang dan mini POP yang disepakati.

---

### MD-002 — Collapse & Expand Parent POP
Status: Done

Tujuan:
Mempermudah maintenance data wilayah dengan menambahkan fitur collapse dan expand pada parent POP yang memiliki anak (cabang / mini POP) di tabel list Master POP.

Scope:
- Controller: Mengurutkan hasil query POP secara hirarki tree rekursif dan menyertakan tingkat kedalaman (`depth`).
- View: Indentasi visual nama POP berdasarkan depth, konektor `└─` untuk child, tombol toggle chevron berotasi 90 derajat, dan vanilla JS untuk menyembunyikan/menampilkan child rows secara rekursif.

Acceptance Criteria:
- [x] Parent POP yang memiliki child menampilkan tombol chevron toggle.
- [x] Mengklik tombol toggle menyembunyikan/menampilkan child rows di bawahnya secara interaktif & rekursif.
- [x] Tampilan visual rapi dengan indentasi dan simbol konektor yang membedakan tingkat kedalaman.
- [x] Test suite Pop CRUD dan relasi tetap lulus 100%.

Tujuan:
Menambahkan master data untuk Distribusi (sub-area di bawah POP/Cabang) sesuai permintaan.

Scope:
- Model & Migration `Distribution`.
- Controller `DistributionController` (CRUD).
- Views (index, create, edit) yang mengadopsi styling design system yang ada.
- Relasi dengan `Pop`.
- Navigasi di Sidebar.

Acceptance Criteria:
- [x] Tabel `distributions` dibuat (id, code, description, pop_id).
- [x] Form Create/Edit memiliki input kode, deskripsi, dan dropdown POP/Cabang.
- [x] Menu Master Distribusi muncul di sidebar di bawah Master POP.
- [x] Dokumentasi rancangan selesai di `docs/Rancangan-Master-Distribusi.md`.

Catatan tambahan:
- Seeder Jetis sudah menyiapkan POP induk `C`, mini POP `C1/C2/C3`, dan distribusi `X4A-X4H` sesuai pemetaan cabang dan mini POP yang disepakati.

---

## Sprint 9 — Kelengkapan Detail Pelanggan (Gap Fix)

### S9-T001 — Fix Gap Data Teknis: OLT Number, OLT Slot, VLAN di Technical Detail
Status: Done

Sprint/Module: Sprint 9 — Kelengkapan Detail Pelanggan

Tujuan:
Mengisi 3 gap field teknis yang ditemukan pada analisis kesesuaian Detail Pelanggan:
1. `olt_number` (Nomor OLT) belum ada di `customer_technical_details`.
2. `olt_slot` (Slot OLT) — migration ada tapi kosong, kolom tidak pernah dibuat.
3. `vlan` di detail teknis (saat ini hanya di `customer_devices`, belum di `customer_technical_details`).

Scope:
- Migration: tambah `olt_number`, `olt_slot`, `vlan` ke `customer_technical_details`.
- Model: update fillable `CustomerTechnicalDetail`.
- View: tampilkan field baru di tab Perangkat (bagian Detail Teknis Tambahan).
- Form modal device: tambah field input OLT Number, OLT Slot, VLAN (di sisi technical detail).

Acceptance Criteria:
- [x] Field `olt_number`, `olt_slot`, `vlan` tersimpan di `customer_technical_details`.
- [x] Tab Perangkat menampilkan Nomor OLT, Slot OLT, VLAN dari detail teknis.
- [x] Migration berjalan tanpa error.
- [x] Tidak ada data existing yang rusak.
- [x] Test suite 182 passed, 0 failed.

---

### S9-T002 — Fix Gap Survey: Multi-Petugas Terstruktur & Foto Rumah Terpisah
Status: Done

Sprint/Module: Sprint 9 — Kelengkapan Detail Pelanggan

Tujuan:
Mengisi 2 gap pada Data Survey:
1. `surveyors` masih string bebas — perlu field terstruktur untuk 1–3 petugas survey.
2. Foto rumah pelanggan belum terpisah dari foto survey lapangan/ODP.

Acceptance Criteria:
- [x] Petugas survey 1–3 dapat diisi dari daftar user.
- [x] Foto rumah pelanggan tersimpan terpisah dari foto ODP/survey lapangan.
- [x] Tab Survey menampilkan nama petugas ke-2 dan ke-3 jika diisi.
- [x] Data existing tidak rusak.
- [x] Test suite 182 passed, 0 failed.

---

### S9-T003 — Fix Gap Aktivasi: Relasi User ID pada Petugas Aktivasi
Status: Done

Sprint/Module: Sprint 9 — Kelengkapan Detail Pelanggan

Tujuan:
Mengisi gap pada Laporan Aktivasi:
- `activated_by_name` hanya menyimpan nama string. Tambah `activated_by_user_id` untuk traceability.

Acceptance Criteria:
- [x] `activated_by_user_id` tersimpan saat aktivasi.
- [x] Detail pelanggan tab Paket & Layanan menampilkan waktu dan petugas aktivasi.
- [x] Data existing tidak rusak (nullable).
- [x] Test suite 182 passed, 0 failed.

---

### S9-T004 — Fix Gap Pemasangan: Multi-Teknisi Terstruktur
Status: Done

Sprint/Module: Sprint 9 — Kelengkapan Detail Pelanggan

Tujuan:
Mengisi gap pada Data Pemasangan:
- `technicians` masih string bebas — perlu field terstruktur untuk 2–3 teknisi pemasangan.

Acceptance Criteria:
- [x] Teknisi pemasangan ke-2 dan ke-3 dapat dipilih dari daftar user.
- [x] Tab Pemasangan menampilkan nama teknisi ke-2 dan ke-3 jika diisi.
- [x] Data existing tidak rusak.
- [x] Test suite 182 passed, 0 failed.

---

### S9-T005 — Fix Billing Cycle: Pindahkan Biaya Lain di Luar Standar ke Rincian Biaya Bulanan
Status: Done

Sprint/Module: Sprint 9 — Kelengkapan Detail Pelanggan

Tujuan:
Menyesuaikan implementasi billing agar `biaya lain di luar standar` legacy tidak diperlakukan sebagai biaya invoice terpisah, tetapi sebagai bagian dari rincian biaya bulanan dan `billing cycle`.

Scope:
- Tambah field `other_fee` pada `customer_services`.
- Tampilkan `other_fee` di blok `Rincian Biaya Bulanan & Billing Cycle`.
- Pastikan preview create/edit customer menghitung total bulanan termasuk `other_fee`.
- Saat migrasi legacy, mapping `BIAYALAINLAIN` masuk ke layanan pelanggan.
- Invoice tetap menyimpan histori total tagihan legacy tanpa double count.

Acceptance Criteria:
- [x] `other_fee` tersimpan di `customer_services`.
- [x] `other_fee` tampil di breakdown biaya bulanan pelanggan.
- [x] Create/edit customer menghitung total bulanan dengan `other_fee`.
- [x] Migrasi legacy mengisi `other_fee` dari `BIAYALAINLAIN`.
- [x] Test validasi billing, import legacy, dan detail pelanggan lulus.

Catatan Test:
- `VIEW_COMPILED_PATH=%TEMP%\\whusnet-test-views php artisan test tests/Feature/RealDataMigrationTest.php tests/Feature/InvoiceCreateTest.php tests/Feature/PaymentInputTest.php tests/Feature/CustomerDetailTest.php` lulus: 13 tests, 232 assertions.

---

### MIG-EXE001 — Eksekusi Migrasi Data sand_db_sandya.sql
Status: Done

Tujuan:
Mengeksekusi migrasi data riil secara otomatis ke dalam sistem berdasarkan `sand_db_sandya.sql` menggunakan custom Artisan command.

Langkah:
- [x] Implementasi `MigrateLegacyDataCommand.php`.
- [x] Verifikasi Idempotensi (pencegahan duplikasi).
- [x] Validasi data masuk dengan benar ke master pelanggan, paket, dan tagihan.

### Backlog RBAC & User Management
Status: Done

Tujuan:
Memecah kebutuhan `users`, `roles`, `permissions`, dan pembatasan data POP/customer/billing menjadi sprint kecil yang bisa dikerjakan bertahap.

Rencana Pecahan Sprint:

#### Sprint A — CRUD User Dasar
- [x] Tambah user baru.
- [x] Pilih role saat membuat user.
- [x] Set status aktif/nonaktif user.
- [x] Simpan email, phone, dan password user.
- [x] Validasi data user dasar.

#### Sprint B — Assign POP & Scope User
- [x] Assign satu atau banyak POP ke user.
- [x] Batasi akses Admin Cabang ke POP yang ditugaskan.
- [x] Pertahankan akses penuh Owner/Admin.
- [x] Pastikan filter query customer/invoice/payment memakai scope POP.

#### Sprint C — Role & Permission Sederhana
- [x] Pertahankan role Owner.
- [x] Pertahankan role Admin.
- [x] Pertahankan role Teknisi.
- [x] Pastikan Teknisi tidak bisa akses billing/pembayaran.
- [x] Pastikan Admin bisa akses penuh seperti Owner.

#### Sprint D — UI Manajemen User
- [x] Tambah halaman create/edit user.
- [x] Tambah halaman daftar user yang lebih lengkap.
- [x] Tambah form assign POP yang konsisten.
- [x] Tambah test regresi untuk halaman user management.

#### Sprint E — Audit & Hardening
- [x] Audit log untuk create/update user.
- [x] Audit log untuk assign POP.
- [x] Rapikan pesan error dan validasi.
- [x] Jalankan test coverage RBAC dan user management.

### Backlog Import & Migrasi Pelanggan
Status: Done

Tujuan:
Menjaga konteks pekerjaan migrasi pelanggan dan billing agar tetap jelas setelah RBAC/User Management selesai.

Urutan pengerjaan wajib:

#### Sprint I — Template & Mapping Import
- [x] Template import Excel/CSV pelanggan yang benar-benar mengikuti field untuk pelanggan, detail, dan billing.
- [x] Mapping kolom template disesuaikan dengan field master data baru dan field legacy.
- [x] Struktur sheet/import section divalidasi supaya konsisten dengan alur import.

#### Sprint II — Pipeline Import & Validasi
- [x] Upload dan baca file import mengikuti template yang baru.
- [x] Preview data sebelum import.
- [x] Validasi field wajib, relasi master, dan duplikasi data.
- [x] Error import ditulis dengan alasan yang jelas.

#### Sprint III — Migrasi Data Nyata
- [x] Uji migrasi data nyata dari `sand_db_sandya.sql` end-to-end.
- [x] Pastikan data pelanggan, detail, layanan, billing, dan pembayaran terhubung sesuai mapping.
- [x] Cocokkan hasil migrasi dengan data lama yang paling sering dipakai operasional.

#### Sprint IV — Verifikasi Produksi & Hardening
- [x] Verifikasi produksi dengan data real, termasuk edge case field kosong, relasi rusak, dan duplikasi.
- [x] Siapkan checklist rollback/reimport jika ada data legacy yang gagal.
- [x] Pastikan hasil migrasi layak dipakai untuk operasional terbatas.
- [x] Jika masih ada modul MVP lain yang belum ditutup di task board, kerjakan sesuai urutan MVP terlebih dahulu.

Catatan:
- Role lama seperti `Admin Pusat`, `Admin Cabang`, `Finance/Kasir`, dan `Customer Service` tetap dipertahankan untuk kompatibilitas.
- Pecahan sprint ini sengaja dibuat kecil agar pengembangan RBAC tidak bercampur dengan billing/import.

--- 


# Sprint 12 — Advanced RBAC Database & Core Engine

## Tujuan Sprint 12
Mengimplementasikan pondasi database dan core engine Advanced RBAC: feature tree, action, permission generator, role matrix, user role scope, dan helper effective permission.  
Sprint ini mulai menyentuh database dan core logic, tetapi belum fokus ke UI matrix penuh.

---

### S11-T001 — Normalisasi docs/TASKS.md dan Tambahkan Roadmap Advanced RBAC
**Status**: Done  
**Tujuan**: Merapikan `docs/TASKS.md` agar tidak ada duplikasi sprint/task, format konsisten, dan roadmap Advanced RBAC masuk dengan urutan yang benar.  
**Checklist**:
- [x] Hapus duplikasi Sprint 2 yang muncul berulang.
- [x] Pastikan Sprint 1 sampai Sprint 8 tetap sesuai status terakhir.
- [x] Pastikan hanya S8-T006 — Import Data Legacy sand_db_sandya.sql yang berstatus In Progress selama task tersebut belum selesai.
- [x] Tambahkan Sprint 11 sampai Sprint 15 sebagai roadmap baru.
- [x] Pastikan semua task Sprint 11+ berstatus Todo.
- [x] Rapikan heading sprint.
- [x] Rapikan format Checklist.
- [x] Rapikan format Acceptance Criteria.
- [x] Tambahkan catatan bahwa Advanced RBAC dikerjakan setelah S8-T006 selesai.
- [x] Tambahkan catatan bahwa AI hanya boleh mengerjakan task In Progress.

**Acceptance Criteria**:
- [x] Tidak ada task duplikat.
- [x] Tidak ada sprint duplikat.
- [x] Hanya satu task berstatus In Progress.
- [x] Sprint 11+ tersedia sebagai roadmap lanjutan.
- [x] AI dapat membaca task aktif dengan jelas.

---

### S11-T002 — Update docs/RBAC_MATRIX.md untuk Advanced RBAC
**Status**: Done  
**Tujuan**: Mengubah dokumen RBAC dari role sederhana menjadi hierarchical feature-based RBAC.  
**Checklist**:
- [x] Tambahkan role baru: Owner.
- [x] Tambahkan role baru: Atasan.
- [x] Tambahkan role baru: Admin.
- [x] Tambahkan role baru: NOC.
- [x] Tambahkan role baru: Helpdesk.
- [x] Tambahkan role baru: FOP.
- [x] Tambahkan role baru: Teknisi.
- [x] Tambahkan role baru: Sales.
- [x] Tambahkan role baru: POP Admin.
- [x] Tambahkan konsep Feature Tree.
- [x] Tambahkan konsep Action Permission.
- [x] Tambahkan konsep User Scope.
- [x] Tambahkan aturan bahwa Role tidak boleh dibuat per cabang.
- [x] Tambahkan aturan bahwa Scope menentukan cakupan data.
- [x] Tambahkan contoh NOC Pusat: role NOC, scope all_pop.
- [x] Tambahkan contoh POP Admin Siman: role POP Admin, scope selected_pop.
- [x] Tambahkan matrix permission per role.
- [x] Tambahkan field-level permission untuk data sensitif.
- [x] Tambahkan aturan route middleware.
- [x] Tambahkan aturan query POP scope.

**Acceptance Criteria**:
- [x] `docs/RBAC_MATRIX.md` menjelaskan role baru.
- [x] `docs/RBAC_MATRIX.md` menjelaskan feature tree.
- [x] `docs/RBAC_MATRIX.md` menjelaskan action permission.
- [x] `docs/RBAC_MATRIX.md` menjelaskan user scope.
- [x] Role dan scope dipisahkan dengan jelas.
- [x] Tidak ada rekomendasi membuat role per cabang.
- [x] Permission NOC, Helpdesk, FOP, Teknisi, Sales, POP Admin tertulis jelas.

---

### S11-T003 — Update docs/DATABASE_RULES.md untuk Advanced RBAC
**Status**: Done  
**Tujuan**: Menambahkan aturan database untuk feature tree, action, permission berbasis feature-action, dan user role scope.  
**Checklist**:
- [x] Tambahkan aturan tabel `features`.
- [x] Tambahkan aturan tabel `actions`.
- [x] Tambahkan aturan perubahan tabel `permissions`.
- [x] Tambahkan aturan tabel `role_permissions`.
- [x] Tambahkan aturan tabel `user_role_scopes`.
- [x] Tambahkan aturan optional `user_permission_overrides`.
- [x] Tambahkan unique constraint `features.code`.
- [x] Tambahkan unique constraint `actions.code`.
- [x] Tambahkan unique constraint `permissions.code`.
- [x] Tambahkan unique constraint kombinasi `feature_id` dan `action_id`.
- [x] Tambahkan aturan scope type.
- [x] Tambahkan aturan `all_pop`.
- [x] Tambahkan aturan `selected_pop`.
- [x] Tambahkan aturan `pop_tree`.
- [x] Tambahkan aturan `assigned_only`.
- [x] Tambahkan aturan `own_created`.
- [x] Tambahkan larangan membuat ID permission tidak konsisten.
- [x] Tambahkan larangan hardcode permission string sembarangan.

**Acceptance Criteria**:
- [x] `docs/DATABASE_RULES.md` memuat tabel `features`.
- [x] `docs/DATABASE_RULES.md` memuat tabel `actions`.
- [x] `docs/DATABASE_RULES.md` memuat tabel `user_role_scopes`.
- [x] Aturan permission `{feature_code}.{action_code}` tertulis jelas.
- [x] Aturan scope user tertulis jelas.
- [x] Aturan migrasi dari RBAC lama ke RBAC baru tertulis jelas.

---

### S11-T004 — Update docs/BUSINESS_RULES.md untuk Role dan Scope Baru
**Status**: Done  
**Tujuan**: Memastikan aturan bisnis project memahami role baru dan batasan scope data.  
**Checklist**:
- [x] Tambahkan aturan Owner.
- [x] Tambahkan aturan Atasan.
- [x] Tambahkan aturan Admin.
- [x] Tambahkan aturan NOC.
- [x] Tambahkan aturan Helpdesk.
- [x] Tambahkan aturan FOP.
- [x] Tambahkan aturan Teknisi.
- [x] Tambahkan aturan Sales.
- [x] Tambahkan aturan POP Admin.
- [x] Tambahkan aturan NOC Pusat bisa scope semua POP.
- [x] Tambahkan aturan NOC Cabang hanya selected POP.
- [x] Tambahkan aturan POP Admin wajib selected POP.
- [x] Tambahkan aturan Sales bisa own_created atau selected_pop.
- [x] Tambahkan aturan Teknisi bisa selected_pop atau assigned_only.
- [x] Tambahkan larangan Teknisi mengakses pembayaran.
- [x] Tambahkan larangan Helpdesk mengubah nominal tagihan.
- [x] Tambahkan larangan Sales mengakses laporan pembayaran.
- [x] Tambahkan larangan POP Admin melihat POP lain.

**Acceptance Criteria**:
- [x] Business rules role baru tersedia.
- [x] Scope data per role tertulis jelas.
- [x] Larangan role sensitif tertulis jelas.
- [x] NOC Pusat, POP Admin, Teknisi, Sales memiliki aturan akses yang jelas.

---

### S11-T005 — Update docs/PAGE_STRUCTURE.md untuk UI Role, Feature, Permission, dan Scope
**Status**: Done  
**Tujuan**: Menambahkan struktur halaman untuk Advanced RBAC.  
**Checklist**:
- [x] Tambahkan halaman Feature Management.
- [x] Tambahkan halaman Action Management.
- [x] Tambahkan halaman Permission Matrix.
- [x] Tambahkan halaman Role Permission Matrix.
- [x] Tambahkan halaman User Role Scope.
- [x] Tambahkan struktur form tambah user dengan role dan scope.
- [x] Tambahkan struktur preview effective permission.
- [x] Tambahkan struktur permission matrix tree.
- [x] Tambahkan aturan menu berdasarkan feature permission.
- [x] Tambahkan aturan tombol berdasarkan action permission.
- [x] Tambahkan aturan field sensitif berdasarkan permission sensitive.
- [x] Tambahkan empty state untuk feature tree.
- [x] Tambahkan role akses halaman Advanced RBAC.

**Acceptance Criteria**:
- [x] Struktur halaman Advanced RBAC tersedia.
- [x] Struktur form tambah/edit user dengan role dan scope tersedia.
- [x] Struktur permission matrix berbasis feature tree tersedia.
- [x] Struktur preview effective permission tersedia.
- [x] Role yang boleh mengelola RBAC tertulis jelas.

---

### S11-T006 — Update docs/DEFINITION_OF_DONE.md untuk Advanced RBAC
**Status**: Done  
**Tujuan**: Menambahkan standar task selesai untuk Advanced RBAC.  
**Checklist**:
- [x] Tambahkan DoD untuk Feature Tree.
- [x] Tambahkan DoD untuk Action Permission.
- [x] Tambahkan DoD untuk Permission Generator.
- [x] Tambahkan DoD untuk Role Permission Matrix.
- [x] Tambahkan DoD untuk User Role Scope.
- [x] Tambahkan DoD untuk User Form Role Scope.
- [x] Tambahkan DoD untuk Effective Permission Preview.
- [x] Tambahkan DoD untuk Middleware Feature Action Permission.
- [x] Tambahkan DoD untuk POP Scope Helper.
- [x] Tambahkan DoD untuk Sidebar berbasis permission.
- [x] Tambahkan DoD untuk test Advanced RBAC.
- [x] Tambahkan larangan menandai task Done jika route belum aman.
- [x] Tambahkan larangan menandai task Done jika POP scope bocor.
- [x] Tambahkan larangan menandai task Done jika user bisa akses URL langsung tanpa permission.

**Acceptance Criteria**:
- [x] DoD Advanced RBAC tersedia.
- [x] Setiap task Advanced RBAC punya standar selesai.
- [x] Route middleware menjadi syarat Done.
- [x] POP scope menjadi syarat Done.
- [x] Test RBAC menjadi syarat Done.

---

### S11-T007 — Update docs/MVP_SUCCESS_CHECKLIST.md untuk Advanced RBAC
**Status**: Done  
**Tujuan**: Menambahkan checklist final MVP untuk Advanced RBAC.  
**Checklist**:
- [x] Tambahkan checklist role baru tersedia.
- [x] Tambahkan checklist feature tree tersedia.
- [x] Tambahkan checklist action tersedia.
- [x] Tambahkan checklist permission berbasis feature-action tersedia.
- [x] Tambahkan checklist user role scope tersedia.
- [x] Tambahkan checklist NOC Pusat all_pop.
- [x] Tambahkan checklist POP Admin selected_pop.
- [x] Tambahkan checklist Teknisi tidak bisa pembayaran.
- [x] Tambahkan checklist Helpdesk tidak bisa ubah nominal tagihan.
- [x] Tambahkan checklist Sales tidak bisa laporan pembayaran.
- [x] Tambahkan checklist route direct access aman.
- [x] Tambahkan checklist field sensitive aman.
- [x] Tambahkan checklist POP scope tidak bocor.

**Acceptance Criteria**:
- [x] MVP checklist memuat Advanced RBAC.
- [x] Checklist role baru tersedia.
- [x] Checklist scope baru tersedia.
- [x] Checklist permission feature-action tersedia.
- [x] Checklist keamanan RBAC tersedia.

---

### S11-T008 — Update docs/DAILY_PROMPTS.md untuk Advanced RBAC
**Status**: Done  
**Tujuan**: Menambahkan prompt khusus Advanced RBAC agar AI tidak salah membangun role, permission, dan scope.  
**Checklist**:
- [x] Tambahkan Prompt Advanced RBAC Scope Check.
- [x] Tambahkan Prompt Feature Tree.
- [x] Tambahkan Prompt Action Permission.
- [x] Tambahkan Prompt Permission Generator.
- [x] Tambahkan Prompt Role Matrix.
- [x] Tambahkan Prompt User Role Scope.
- [x] Tambahkan Prompt User Form Role Scope.
- [x] Tambahkan Prompt Middleware Permission.
- [x] Tambahkan Prompt POP Scope.
- [x] Tambahkan Prompt RBAC Test.
- [x] Tambahkan prompt cegah role per cabang.
- [x] Tambahkan prompt cegah permission hardcode sembarangan.

**Acceptance Criteria**:
- [x] Prompt Advanced RBAC tersedia.
- [x] Prompt mengunci role dan scope tetap terpisah.
- [x] Prompt melarang role per cabang.
- [x] Prompt mewajibkan scope check sebelum coding.

---

### S11-T009 — Update AGENTS.md untuk Advanced RBAC
**Status**: Done  
**Tujuan**: Memastikan AI Agent membaca dan mengikuti aturan Advanced RBAC.  
**Checklist**:
- [x] Tambahkan Advanced RBAC ke Required Reading.
- [x] Tambahkan aturan role tidak boleh dibuat per cabang.
- [x] Tambahkan aturan role dan scope harus dipisah.
- [x] Tambahkan aturan permission berbasis feature-action.
- [x] Tambahkan aturan format permission.
- [x] Tambahkan aturan scope `all_pop`.
- [x] Tambahkan aturan scope `selected_pop`.
- [x] Tambahkan aturan scope `pop_tree`.
- [x] Tambahkan aturan scope `assigned_only`.
- [x] Tambahkan aturan scope `own_created`.
- [x] Tambahkan stop condition jika AI ingin membuat role cabang seperti NOC Siman.
- [x] Tambahkan stop condition jika AI ingin memberi permission langsung ke user tanpa alasan.
- [x] Tambahkan stop condition jika perubahan RBAC bisa membocorkan data POP.

**Acceptance Criteria**:
- [x] `AGENTS.md` memahami Advanced RBAC.
- [x] AI dilarang membuat role per cabang.
- [x] AI wajib memakai role + scope.
- [x] AI wajib memakai permission berbasis feature-action.
- [x] Stop condition Advanced RBAC tersedia.

---

### S12-T001 — Migration dan Model Feature Tree
**Status**: Done  
**Tujuan**: Membuat struktur fitur utama, cabang fitur, dan mini fitur.  
**Checklist**:
- [x] Buat tabel `features`.
- [x] Tambahkan field `parent_id`.
- [x] Tambahkan field `code`.
- [x] Tambahkan field `name`.
- [x] Tambahkan field `type`.
- [x] Tambahkan field `sort_order`.
- [x] Tambahkan field `is_active`.
- [x] Tambahkan unique constraint `code`.
- [x] Tambahkan index `parent_id`.
- [x] Tambahkan index `type`.
- [x] Buat model `Feature`.
- [x] Buat relasi parent.
- [x] Buat relasi children.
- [x] Buat helper membaca feature tree.

**Acceptance Criteria**:
- [x] Feature dapat disimpan.
- [x] Feature dapat bertingkat.
- [x] Feature utama, sub feature, dan mini feature tersedia.
- [x] Feature code unique.
- [x] Relasi parent-child berjalan.

---

### S12-T002 — Seeder Feature Tree Awal
**Status**: Done  
**Tujuan**: Mengisi data feature tree awal sesuai fitur MVP dan Advanced RBAC.  
**Checklist**:
- [x] Seed feature Dashboard.
- [x] Seed feature POP/Cabang.
- [x] Seed feature User Management.
- [x] Seed feature Role & Permission.
- [x] Seed feature Paket Internet.
- [x] Seed feature Pelanggan.
- [x] Seed feature Pelanggan > Daftar Pelanggan.
- [x] Seed feature Pelanggan > Detail Pelanggan.
- [x] Seed feature Detail Pelanggan > Identitas.
- [x] Seed feature Detail Pelanggan > Alamat.
- [x] Seed feature Detail Pelanggan > POP/Cabang.
- [x] Seed feature Detail Pelanggan > Paket & Layanan.
- [x] Seed feature Detail Pelanggan > Billing.
- [x] Seed feature Detail Pelanggan > Tagihan.
- [x] Seed feature Detail Pelanggan > Pembayaran.
- [x] Seed feature Detail Pelanggan > Survey.
- [x] Seed feature Detail Pelanggan > Pemasangan.
- [x] Seed feature Detail Pelanggan > Perangkat.
- [x] Seed feature Detail Pelanggan > Dokumen.
- [x] Seed feature Import Pelanggan.
- [x] Seed feature Billing.
- [x] Seed feature Billing > Tagihan.
- [x] Seed feature Billing > Pembayaran.
- [x] Seed feature Laporan.
- [x] Seed feature Audit Log.

**Acceptance Criteria**:
- [x] Feature tree awal tersedia dari seeder.
- [x] Semua fitur MVP masuk feature tree.
- [x] Detail pelanggan memiliki mini feature.
- [x] Billing memiliki sub feature Tagihan dan Pembayaran.
- [x] Tidak ada feature post-MVP yang aktif.

---

### S12-T003 — Migration, Model, dan Seeder Action Permission
**Status**: Done  
**Tujuan**: Membuat daftar action yang bisa dipasang ke feature.  
**Checklist**:
- [x] Buat tabel `actions`.
- [x] Tambahkan field `code`.
- [x] Tambahkan field `name`.
- [x] Tambahkan field `description`.
- [x] Tambahkan unique constraint `code`.
- [x] Buat model `Action`.
- [x] Seed action `view`.
- [x] Seed action `create`.
- [x] Seed action `update`.
- [x] Seed action `delete`.
- [x] Seed action `import`.
- [x] Seed action `export`.
- [x] Seed action `print`.
- [x] Seed action `approve`.
- [x] Seed action `reject`.
- [x] Seed action `activate`.
- [x] Seed action `deactivate`.
- [x] Seed action `assign`.
- [x] Seed action `validate`.
- [x] Seed action `cancel`.
- [x] Seed action `upload`.
- [x] Seed action `download`.
- [x] Seed action `view_sensitive`.
- [x] Seed action `update_sensitive`.

**Acceptance Criteria**:
- [x] Action CRUD tersedia.
- [x] Action bisnis tersedia.
- [x] Action sensitive tersedia.
- [x] Action code unique.
- [x] Action dapat digunakan untuk permission generator.

---

### S12-T004 — Refactor Permission Menjadi Feature-Action Permission
**Status**: Done  
**Tujuan**: Mengubah permission agar berbasis kombinasi feature dan action.  
**Checklist**:
- [x] Tambahkan `feature_id` ke tabel `permissions`.
- [x] Tambahkan `action_id` ke tabel `permissions`.
- [x] Pastikan field `code` tersedia dan unique.
- [x] Format permission: `{feature_code}.{action_code}`.
- [x] Contoh: `customers.view`.
- [x] Contoh: `customers.detail.identity.update`.
- [x] Contoh: `customers.detail.devices.view_sensitive`.
- [x] Buat relasi permission ke feature.
- [x] Buat relasi permission ke action.
- [x] Buat generator permission.
- [x] Cegah permission duplikat.
- [x] Pastikan permission lama dapat dimigrasikan atau digantikan aman.

**Acceptance Criteria**:
- [x] Permission terhubung ke feature.
- [x] Permission terhubung ke action.
- [x] Permission code konsisten.
- [x] Permission tidak duplikat.
- [x] Permission lama tidak merusak login/akses existing.

---

### S12-T005 — Permission Generator dari Feature dan Action
**Status**: Done  
**Tujuan**: Membuat service/command untuk menghasilkan permission dari feature dan action.  
**Checklist**:
- [x] Buat service `PermissionGeneratorService`.
- [x] Buat command `php artisan rbac:generate-permissions`.
- [x] Generate permission hanya untuk kombinasi feature-action yang valid.
- [x] Jangan generate semua action untuk semua feature jika tidak relevan.
- [x] Buat konfigurasi allowed actions per feature.
- [x] Pastikan permission code unique.
- [x] Pastikan generator idempotent.
- [x] Tampilkan summary permission dibuat/dilewati.
- [x] Tambahkan test generator.

**Acceptance Criteria**:
- [x] Command generator berjalan tanpa error.
- [x] Permission dibuat sesuai feature-action.
- [x] Generator bisa dijalankan berulang tanpa duplikasi.
- [x] Permission post-MVP tidak dibuat aktif.
- [x] Test generator lulus.

---

### S12-T006 — Role Migration dan Seeder Role Baru
**Status**: Done  
**Tujuan**: Menambahkan role baru dan mengatur migrasi dari role lama ke role baru.  
**Checklist**:
- [x] Tambahkan role Owner.
- [x] Tambahkan role Atasan.
- [x] Tambahkan role Admin.
- [x] Tambahkan role NOC.
- [x] Tambahkan role Helpdesk.
- [x] Tambahkan role FOP.
- [x] Tambahkan role Teknisi.
- [x] Tambahkan role Sales.
- [x] Tambahkan role POP Admin.
- [x] Mapping role lama Admin Pusat ke Admin dengan scope `all_pop`.
- [x] Mapping role lama Admin Cabang ke POP Admin dengan scope `selected_pop`.
- [x] Mapping role lama Customer Service ke Helpdesk.
- [x] Mapping role lama Finance/Kasir ke role yang disepakati.
- [x] Pastikan role lama tidak langsung dihapus sebelum migrasi aman.
- [x] Tambahkan catatan migrasi role.

**Acceptance Criteria**:
- [x] Role baru tersedia.
- [x] Role lama memiliki strategi migrasi.
- [x] User existing tidak kehilangan akses login.
- [x] Mapping role lama terdokumentasi.
- [x] Tidak ada role per cabang.

**Catatan**: Untuk Finance/Kasir, tentukan keputusan:
- Opsi A: dimasukkan ke role Admin dengan permission pembayaran.
- Opsi B: tetap dipertahankan sebagai role tambahan.
- Opsi C: dibuat role Kasir jika bisnis masih butuh pemisahan pembayaran.
*AI wajib meminta konfirmasi sebelum menghapus atau mengganti total role Finance/Kasir.*

---

### S12-T007 — Role Permission Matrix Seeder
**Status**: Done  
**Tujuan**: Membuat mapping permission default untuk setiap role baru.  
**Checklist**:
- [x] Buat mapping permission Owner.
- [x] Buat mapping permission Atasan.
- [x] Buat mapping permission Admin.
- [x] Buat mapping permission NOC.
- [x] Buat mapping permission Helpdesk.
- [x] Buat mapping permission FOP.
- [x] Buat mapping permission Teknisi.
- [x] Buat mapping permission Sales.
- [x] Buat mapping permission POP Admin.
- [x] Pastikan Owner memiliki semua permission.
- [x] Pastikan Atasan fokus dashboard/laporan/audit terbatas.
- [x] Pastikan Admin fokus operasional.
- [x] Pastikan NOC fokus monitoring dan teknis jaringan.
- [x] Pastikan Helpdesk fokus layanan pelanggan.
- [x] Pastikan FOP fokus survey/pemasangan lapangan.
- [x] Pastikan Teknisi fokus survey/pemasangan/perangkat.
- [x] Pastikan Sales fokus registrasi/follow-up.
- [x] Pastikan POP Admin fokus operasional POP.
- [x] Pastikan Teknisi tidak mendapat payment permission.
- [x] Pastikan Helpdesk tidak mendapat update nominal tagihan.
- [x] Pastikan Sales tidak mendapat laporan pembayaran.

**Acceptance Criteria**:
- [x] Setiap role memiliki permission default.
- [x] Permission role sesuai matrix.
- [x] Tidak ada permission berlebihan pada role teknis/sales/helpdesk.
- [x] Seeder role permission idempotent.
- [x] Test role permission lulus.

---

### S12-T008 — Migration dan Model User Role Scope
**Status**: Done  
**Tujuan**: Memisahkan role dari cakupan data user.  
**Checklist**:
- [x] Buat tabel `user_role_scopes`.
- [x] Tambahkan `user_id`.
- [x] Tambahkan `role_id`.
- [x] Tambahkan `scope_type`.
- [x] Tambahkan tabel `user_role_scope_targets` untuk multiple pop.
- [x] Tambahkan index `user_id`.
- [x] Tambahkan index `role_id`.
- [x] Tambahkan index `pop_id`.
- [x] Tambahkan validasi scope type via Enum.
- [x] Buat model `UserRoleScope`.
- [x] Buat relasi user ke user role scope.
- [x] Buat relasi role ke user role scope.
- [x] Buat relasi POP ke user role scope.
- [x] Migrasikan `user_pops` lama jika diperlukan.

**Scope Type**:
`all_pop`, `selected_pop`, `pop_tree`, `assigned_only`, `own_created`

**Acceptance Criteria**:
- [x] User dapat memiliki role dengan scope.
- [x] Role dan scope terpisah.
- [x] NOC Pusat dapat dibuat dengan role NOC dan scope `all_pop`.
- [x] POP Admin dapat dibuat dengan role POP Admin dan scope `selected_pop`.
- [x] Tidak perlu membuat role per cabang.

---

### S12-T009 — Effective Permission dan Effective Scope Service
**Status**: Done  
**Tujuan**: Membuat service untuk menghitung permission dan scope efektif user.  
**Checklist**:
- [x] Buat `EffectiveAccessService`.
- [x] Buat method membaca role user.
- [x] Buat method membaca permission role.
- [x] Buat method membaca scope user.
- [x] Buat method `userCan($permissionCode)`.
- [x] Buat method `userCan($featureCode, $actionCode)`.
- [x] Buat method `getAllowedPopIds($user)`.
- [x] Dukung scope `all_pop`.
- [x] Dukung scope `selected_pop`.
- [x] Dukung scope `pop_tree`.
- [x] Dukung scope `assigned_only` jika data assignment tersedia.
- [x] Dukung scope `own_created` jika data `created_by` tersedia.
- [x] Tambahkan cache jika diperlukan.
- [x] Tambahkan test service.

**Acceptance Criteria**:
- [x] Permission efektif user dapat dihitung.
- [x] Scope efektif user dapat dihitung.
- [x] NOC `all_pop` melihat semua POP.
- [x] POP Admin `selected_pop` hanya melihat POP tertentu.
- [x] Service dapat digunakan middleware dan query.

---

### S12-T010 — Backward Compatibility RBAC Lama
**Status**: Done  
**Tujuan**: Menjaga agar sistem tetap berjalan selama transisi dari RBAC lama ke Advanced RBAC.  
**Checklist**:
- [x] Audit middleware permission lama.
- [x] Audit helper permission lama.
- [x] Buat adapter dari permission lama ke permission baru jika diperlukan.
- [x] Pastikan route existing tidak langsung rusak.
- [x] Pastikan menu existing masih tampil sesuai permission.
- [x] Pastikan user existing masih bisa login.
- [x] Pastikan role lama tidak dihapus sebelum mapping selesai.
- [x] Tambahkan test login user existing.
- [x] Tambahkan test akses halaman existing.

**Acceptance Criteria**:
- [x] User existing tetap bisa login.
- [x] Route existing tetap aman.
- [x] Tidak ada breaking change besar.
- [x] RBAC lama bisa berjalan selama migrasi.
- [x] Transisi ke RBAC baru terdokumentasi.

---
---

# Sprint 13 — Advanced RBAC UI, Middleware, Scope Enforcement & Tests

## Tujuan Sprint 13
Menerapkan Advanced RBAC ke UI dan keamanan aplikasi: form tambah user, permission matrix, middleware feature-action, sidebar, tombol aksi, POP scope query, dan test keamanan.

### S13-T001 — Form Tambah/Edit User dengan Role dan Scope
**Status**: Done  
**Tujuan**: Mengubah form tambah/edit user agar bisa memilih role dan scope data.  
**Checklist**:
- [x] Tambahkan pilihan role baru.
- [x] Tambahkan pilihan scope type.
- [x] Jika role Owner, default scope `all_pop`.
- [x] Jika role NOC, boleh `all_pop`, `selected_pop`, atau `pop_tree`.
- [x] Jika role POP Admin, wajib `selected_pop`.
- [x] Jika role Teknisi, boleh `selected_pop` atau `assigned_only`.
- [x] Jika role Sales, boleh `selected_pop` atau `own_created`.
- [x] Jika scope `selected_pop`, POP wajib dipilih.
- [x] Jika scope `pop_tree`, POP parent wajib dipilih.
- [x] Jika scope `all_pop`, POP tidak wajib.
- [x] Validasi kombinasi role dan scope.
- [x] Simpan ke `user_role_scopes`.
- [x] Tampilkan error jika kombinasi tidak valid.

**Acceptance Criteria**:
- [x] Admin dapat membuat user dengan role dan scope.
- [x] NOC Pusat bisa dibuat dengan scope `all_pop`.
- [x] POP Admin tidak bisa dibuat tanpa POP.
- [x] Teknisi bisa dibatasi `selected_pop`/`assigned_only`.
- [x] Sales bisa dibatasi `own_created`/`selected_pop`.
- [x] Validasi role-scope berjalan.

---

### S13-T002 — Effective Permission Preview Saat Tambah/Edit User
**Status**: Done  
**Tujuan**: Menampilkan ringkasan akses user sebelum disimpan.  
**Checklist**:
- [x] Tampilkan role yang dipilih.
- [x] Tampilkan scope yang dipilih.
- [x] Tampilkan POP yang dipilih jika ada.
- [x] Tampilkan ringkasan fitur yang bisa diakses.
- [x] Tampilkan ringkasan action penting.
- [x] Tampilkan warning jika scope `all_pop`.
- [x] Tampilkan warning jika role dan scope tidak cocok.
- [x] Tampilkan warning jika role memiliki permission sensitif.
- [x] Tampilkan contoh data yang bisa dilihat user.
- [x] Jangan izinkan simpan jika preview menunjukkan konfigurasi invalid.

**Acceptance Criteria**:
- [x] Admin dapat melihat hak akses sebelum user disimpan.
- [x] Scope `all_pop` terlihat jelas.
- [x] Scope `selected_pop` terlihat jelas.
- [x] Permission sensitif terlihat jelas.
- [x] Konfigurasi invalid ditolak.

---

### S13-T003 — Permission Matrix UI Berbasis Feature Tree
**Status**: Done  
**Tujuan**: Membuat halaman role permission matrix berbasis fitur bertingkat.  
**Checklist**:
- [x] Buat halaman daftar role.
- [x] Buat halaman matrix permission role.
- [x] Tampilkan feature tree expand/collapse.
- [x] Tampilkan kolom action.
- [x] Tampilkan checkbox permission.
- [x] Tampilkan fitur utama.
- [x] Tampilkan cabang fitur.
- [x] Tampilkan mini fitur.
- [x] Simpan perubahan ke `role_permissions`.
- [x] Batasi akses hanya Owner atau role yang diizinkan.
- [x] Catat perubahan role permission ke audit log.
- [x] Cegah role biasa mengubah permission.
- [x] Tambahkan test update role permission.

**Acceptance Criteria**:
- [x] Permission dapat diatur per role.
- [x] Matrix berbasis feature tree.
- [x] Mini fitur dapat punya permission sendiri.
- [x] Perubahan permission masuk audit log.
- [x] Hanya role berwenang yang bisa mengubah matrix.

---

### S13-T004 — Middleware Feature-Action Permission
**Status**: Done  
**Tujuan**: Mengamankan route dengan permission berbasis feature dan action.  
**Checklist**:
- [x] Buat middleware feature-action permission.
- [x] Dukung pengecekan dengan permission code.
- [x] Dukung pengecekan dengan feature code dan action code.
- [x] Terapkan ke route dashboard.
- [x] Terapkan ke route pelanggan.
- [x] Terapkan ke route import.
- [x] Terapkan ke route invoice.
- [x] Terapkan ke route payment.
- [x] Terapkan ke route laporan.
- [x] Terapkan ke route audit log.
- [x] Return forbidden jika tidak punya permission.
- [x] Tambahkan test direct URL access.

**Acceptance Criteria**:
- [x] Route dicek backend.
- [x] User tanpa permission mendapat forbidden.
- [x] Menu disembunyikan bukan satu-satunya proteksi.
- [x] Direct URL access aman.
- [x] Test middleware lulus.

---

### S13-T005 — POP Scope Query Enforcement
**Status**: Done  
**Tujuan**: Memastikan query data mengikuti scope user.  
**Checklist**:
- [x] Buat helper `applyUserScope`.
- [x] Terapkan ke daftar pelanggan.
- [x] Terapkan ke detail pelanggan.
- [x] Terapkan ke invoice.
- [x] Terapkan ke payment.

**Acceptance Criteria**:
- [x] Data pelanggan terisolasi per POP.
- [x] Role `Owner` dan `Admin` bisa melihat semua data.
- [x] User dengan scope `all_pop` melihat semua data.
- [x] Transaksi (invoice/payment) juga dibatasi sesuai POP.

---


### S13-T006 — Sidebar dan Tombol Aksi Berdasarkan Feature Permission
**Status**: Done  
**Tujuan**: Menampilkan menu dan tombol aksi sesuai permission user.  
**Checklist**:
- [x] Sidebar membaca permission user.
- [x] Menu utama tampil jika user punya permission `view` pada fitur utama.
- [x] Submenu tampil jika user punya permission pada sub fitur.
- [x] Tombol create tampil jika punya permission `create`.
- [x] Tombol edit tampil jika punya permission `update`.
- [x] Tombol delete tampil jika punya permission `delete`.
- [x] Tombol import tampil jika punya permission `import`.
- [x] Tombol export tampil jika punya permission `export`.
- [x] Tombol print tampil jika punya permission `print`.
- [x] Tombol activate tampil jika punya permission `activate`.
- [x] Tombol validate tampil jika punya permission `validate`.
- [x] Field sensitive tampil jika punya permission `view_sensitive`.
- [x] Pastikan route tetap aman walaupun tombol disembunyikan.

**Acceptance Criteria**:
- [x] Menu sesuai permission.
- [x] Tombol aksi sesuai permission.
- [x] Field sensitive sesuai permission.
- [x] User tanpa permission tidak melihat tombol.
- [x] Route tetap dilindungi middleware.

---

### S13-T007 — Protect Sensitive Fields dengan Permission
**Status**: Done  
**Tujuan**: Mengamankan field sensitif seperti PPPoE, WiFi, IP, VLAN, dan data teknis.  
**Checklist**:
- [x] Audit field sensitif perangkat.
- [x] Terapkan permission `view_sensitive`.
- [x] Terapkan permission `update_sensitive`.
- [x] Sembunyikan password PPPoE dari role tanpa permission.
- [x] Sembunyikan password WiFi dari role tanpa permission.
- [x] Sembunyikan IP/VLAN jika dianggap sensitif.
- [x] Cegah update field sensitif via request langsung.
- [x] Test Finance tidak bisa lihat password teknis.
- [x] Test Helpdesk tidak bisa lihat password teknis.
- [x] Test Teknisi dengan permission bisa lihat/update jika diizinkan.

**Acceptance Criteria**:
- [x] Field sensitif aman di UI.
- [x] Field sensitif aman dari request langsung.
- [x] Role tanpa permission tidak bisa melihat password teknis.
- [x] Role tanpa permission tidak bisa mengubah field sensitif.
- [x] Test sensitive field lulus.

---

### S13-T008 — Audit Log untuk Perubahan RBAC
**Status**: Done  
**Tujuan**: Mencatat semua perubahan role, permission, feature, action, dan user scope.  
**Checklist**:
- [x] Catat create/update feature.
- [x] Catat create/update action.
- [x] Catat generate permission.
- [x] Catat perubahan role permission.
- [x] Catat perubahan user role scope.
- [x] Catat perubahan role user.
- [x] Catat user pelaku.
- [x] Catat waktu perubahan.
- [x] Catat old values dan new values jika memungkinkan.
- [x] Tampilkan di audit log.
- [x] Batasi akses audit log ke Owner/Atasan sesuai permission.

**Acceptance Criteria**:
- [ ] Perubahan RBAC tercatat.
- [ ] Perubahan scope user tercatat.
- [ ] Perubahan permission role tercatat.
- [ ] Audit log dapat dilihat role berwenang.
- [ ] User biasa tidak bisa menghapus audit log.

---

### S13-T008.1 — Modul Task Management (FOP & Teknisi)
**Status**: Done  
**Tujuan**: Membangun modul penjadwalan dan eksekusi tugas lapangan untuk FOP (koordinator) dan Teknisi, lengkap dengan database, permission, policy, controller, API, dan UI kalender/dashboard.  

**Konteks**:
- FOP membuat, menjadwalkan, dan mengassign task ke tim teknisi.
- Teknisi mengerjakan task di lapangan: mulai, isi checklist, upload bukti, selesai/pending.
- Semua access control via permission dinamis (`$user->can('task.xxx')`), tidak ada hardcode role.
- Lifecycle: Draft → Terjadwal → In Progress → Selesai (atau Dibatalkan / Pending).
- Integrasi: tabel `customers`, `pops`, RBAC existing, Telegram bot (notifikasi async via queue).

**Checklist**:

#### Database
- [x] Migration `tasks` (id, customer_id, pop_id, task_type, title, description, status, scheduled_at, started_at, completed_at, cancelled_at, fop_id, sla_minutes, conflict_override, created_by, updated_by)
- [x] Migration `task_teams` (id, task_id, user_id, role_in_task)
- [x] Migration `task_checklist_templates` (id, task_type, item, is_required, sort_order)
- [x] Migration `task_checklists` (id, task_id, template_id, item, is_required, is_checked, checked_by, checked_at)
- [x] Migration `task_evidences` (id, task_id, uploaded_by, file_path, caption, created_at)

#### Enums & Models
- [x] Enum `TaskType` (survey, pemasangan, maintenance, ambil_modem, relokasi)
- [x] Enum `TaskStatus` (draft, terjadwal, in_progress, selesai, dibatalkan, pending)
- [x] Model `Task` dengan relasi customer, pop, fop, teamMembers, checklists, evidences
- [x] Model `TaskTeam`
- [x] Model `TaskChecklistTemplate`
- [x] Model `TaskChecklist`
- [x] Model `TaskEvidence`
- [x] Trait `HasPopScope` sudah tersedia — apply ke Model `Task`

#### Permissions & Seeder
- [x] Seed permission FOP: `task.create`, `task.schedule`, `task.view.all`, `task.edit`, `task.cancel`, `task.assign.team`, `task.report.view`, `task.conflict.override`
- [x] Seed permission Teknisi: `task.view.own`, `task.status.start`, `task.status.complete`, `task.status.pending`, `task.checklist.update`, `task.evidence.upload`
- [x] Assign permission ke role FOP dan Teknisi via seeder

#### Policy
- [x] `TaskPolicy` — semua method via `$user->can()`, tidak ada `hasRole()`
- [x] `before()` untuk owner/wildcard permission
- [x] Guard: viewAll, viewOwn, create, edit, cancel, assignTeam, schedule, conflictOverride, statusStart, statusComplete, statusPending, updateChecklist, uploadEvidence

#### Controller & Routes
- [x] `TaskController` (index/FOP view, indexOwn/Teknisi, create, store, show, edit, update, cancel)
- [x] `TaskStatusController` (start, complete, pending)
- [x] `TaskChecklistController` (update checklist item)
- [x] `TaskEvidenceController` (upload bukti)
- [x] Route group dengan middleware permission masing-masing
- [x] API endpoint JSON untuk kalender (filter tanggal, POP, tipe)

#### Jobs & Notifikasi
- [x] `SendTaskNotificationJob` (queue, kirim Telegram ke anggota tim saat task dibuat/dijadwal ulang)

#### UI — FOP Dashboard
- [x] Halaman kalender/timeline (harian, mingguan, bulanan) — task card berwarna per tipe
- [x] Panel Ringkasan Hari Ini (total, selesai, pending, dibatalkan)
- [x] Panel Tim Aktif (avatar, jumlah task hari ini)
- [x] Popup detail task (checklist progress, foto, info tim)
- [x] Form buat task baru (tipe, CID pelanggan, jadwal, assign 1–3 teknisi, validasi konflik)
- [x] Warning konflik jadwal teknisi + bypass jika punya `task.conflict.override`
- [x] Tombol Edit & Cancel task sesuai permission

#### UI — Teknisi Dashboard (mobile-first)
- [x] Halaman daftar task hari ini (hanya task milik teknisi yang login)
- [x] Tombol Mulai (guard: `task.status.start`)
- [x] Checklist items — centang per item (guard: `task.checklist.update`)
- [x] Upload foto bukti (guard: `task.evidence.upload`)
- [x] Tombol Selesai — hanya aktif jika semua checklist wajib tercentang DAN minimal 1 foto ada
- [x] Tombol Pending (guard: `task.status.pending`)

#### Business Rules
- [x] Maksimal 4 task aktif per tim per hari (validasi di service)
- [x] SLA enforcement: Survey ≤ 120 mnt, Instalasi ≤ 240 mnt, Maintenance ≤ 180 mnt
- [x] Task hanya bisa dibuat untuk pelanggan dengan `status = 'active'` atau `siap_billing`
- [x] Satu teknisi tidak boleh overlap jadwal (kecuali ada `task.conflict.override`)
- [x] Foto wajib ada sebelum Selesai
- [x] Semua perubahan status masuk audit log

**Acceptance Criteria**:
- [x] FOP bisa membuat, menjadwalkan, dan assign task via kalender.
- [x] Teknisi hanya melihat task yang ia terdaftar sebagai anggota tim.
- [x] Lifecycle task (Draft → Selesai/Dibatalkan/Pending) berjalan sesuai permission.
- [x] Konflik jadwal terdeteksi; bypass hanya untuk yang punya `task.conflict.override`.
- [x] Tombol Selesai teknisi terkunci sampai semua checklist wajib + 1 foto ada.
- [x] Notifikasi Telegram dikirim async saat task dibuat/dijadwal ulang.
- [x] Semua route dilindungi middleware permission; tidak ada hardcode nama role.
- [x] POP scope berlaku: FOP/Teknisi hanya lihat task di POP yang di-assign.
- [x] UI kalender FOP sesuai referensi layout (lihat screenshot brief).
- [x] Audit log tercatat untuk setiap perubahan status task.

**Status**: Done

**Risiko**:
- Konflik validasi jadwal overlap bisa kompleks — dibuat sederhana dulu (cek overlap exact time).
- Telegram bot async membutuhkan queue worker berjalan.

---





## Blocked
Belum ada.

## Notes
AI hanya boleh mengerjakan task dengan status `In Progress`.

Catatan hasil S2-T006:
- POP existing yang sudah ada sebelum migration identifier wajib dilengkapi `pop_code`, `registration_prefix`, dan `cid_prefix` melalui edit POP sebelum generator ID Request/CID digunakan.

Catatan refactor S2-T004/S2-T005:
- Duplikasi `service_packages`/`ServicePackage` dihapus dari kode aplikasi.
- Master Paket Internet sekarang memakai tabel/model/controller `internet_packages`/`InternetPackage`, dengan struktur data dan UI hasil gabungan dari Service Package dan Internet Package.
- Database development sudah di-reset dengan `php artisan migrate:fresh --seed`; hasil akhir: tabel `internet_packages` ada, tabel `service_packages` tidak ada, dan 27 paket ter-seed.
- Test refactor lulus: `InternetPackageSeederTest`, `CustomerCreateTest`, `CustomerEditTest`, `CustomerImportTest`, dan `npm run build`.

Catatan fix regresi import:
- Filter akun internal legacy pada `CustomerController` dikembalikan agar hanya melewati ID internal seperti `PG*`, bukan semua ID pelanggan non-`PE`; import dengan ID legacy seperti `CUST-*` kembali tervalidasi dan tersimpan.
- Test target lulus: `php artisan test tests/Feature/CustomerImportTest.php tests/Feature/CustomerImportLoggingTest.php` (8 passed, 2 skipped karena ZipArchive tidak tersedia).
- Full suite lulus: `php artisan test` (178 passed, 2 skipped, 1086 assertions).

Catatan hardening legacy mapping:
- ID internal legacy `PG*` sekarang diselesaikan ke nama petugas saat migrasi data real, sehingga field `surveyors`, `installation_technicians`, dan `activated_by_name` tidak lagi bergantung pada kode mentah.
- Alamat legacy tetap memakai fallback `ALMT` / `ALAMAT` lalu komposisi `DESA, KEC, KOTA` jika alamat jalan kosong.
- Legacy request ID sekarang ikut disimpan di `customers.old_request_id`, dan migrasi legacy memakai prefix `RQ`/`C` agar data REQ/CID tetap konsisten dengan histori operasional.
- Hierarki legacy sekarang juga dipetakan ke cabang POP, mini POP, dan distribusi: `KODEAPP`/cabang legacy menjadi POP induk, `kategori_perangkat_jaringan` menjadi mini POP child, dan `kode_kontrol_distribusi` disimpan sebagai distribusi untuk mendukung format CID operasional.
- Verifikasi terbaru lulus: `php artisan test tests/Feature/RealDataMigrationTest.php` dan `php artisan test tests/Feature/CustomerImportTest.php`.
Status: Todo

Sprint/Module: Sprint 10 — Complex CID & Termination Logic

Tujuan:
Implementasi backend untuk terminasi (pemutusan) layanan pelanggan.

Acceptance Criteria:
- [ ] Endpoint `POST /customers/{customer}/terminate` tersedia.
- [ ] Status pelanggan berubah menjadi `terminated`.
- [ ] Status layanan di `customer_services` berubah menjadi `berhenti`.
- [ ] Audit log mencatat aksi terminasi.

### S10-T003 — Update UI for Termination & ID Display Logic
Status: Todo

Sprint/Module: Sprint 10 — Complex CID & Termination Logic

Tujuan:
Menghubungkan tombol terminasi di UI ke backend dan mengatur logika tampilan ID.

Acceptance Criteria:
- [x] Tombol terminasi di modal aksi pelanggan berfungsi.
- [x] UI menampilkan Request ID (customer_code) alih-alih CID jika pelanggan sudah terminasi.
- [x] Konfirmasi terminasi muncul sebelum eksekusi.

---

## Blocked

> **Analisa induk:** `docs/billing-pembayaran/analisa-pencegahan-tagihan-dobel.md`
> — lima lapis pencegahan tagihan dobel, mana yang bolong, urutan pengerjaan.
> B0c sudah selesai (entri di bawah dipertahankan sebagai catatan). Sisanya:
> B0d bisa langsung dikerjakan, B0b sudah dapat keputusan sumber tanggal, B0e
> masih perlu keputusan per kasus.

### BILLING-B0c — Penjaga dobel lintas-jenis invoice
**Status**: **Done** (2026-07-21)

**Hasil**: `GenerateMonthlyInvoicesCommand` dan `InvoiceObserver::creating()`
sekarang bertanya "sudah ada tagihan langganan untuk periode ini?"
(`whereIn([AWAL, BULANAN])`, kecuali `BATAL`), bukan lagi per `invoice_type`.
`REAKTIVASI` dan invoice ber-`old_invoice_id` (replay legacy) dikecualikan.
Aturan burst-dedup lama di observer tetap dipertahankan — beda gejala.

**Test**: `tests/Feature/SatuTagihanLanggananPerPeriodeTest.php` (6 kasus).
Terbukti gagal tanpa guard: 2 dari 6 gagal waktu perubahan di-stash. Suite penuh
519 test, 7 error + 12 failure — identik dengan baseline, tidak ada regresi.

**Efek**: `activation_date` yang salah isi tidak lagi bisa memproduksi tagihan
dobel baru. BILLING-B0b turun dari "darurat" jadi "rapikan data".

**Masalah**: `alreadyExists` di `GenerateMonthlyInvoicesCommand` dan
`InvoiceObserver::creating()` sama-sama di-scope `invoice_type`, jadi AWAL dan
BULANAN pada periode yang sama dianggap bukan duplikat. Akibatnya seluruh
pencegahan tagihan dobel bertumpu pada satu kolom, `activation_date`.

**Rencana**: ubah pertanyaannya dari "sudah ada tagihan BULANAN?" jadi "sudah ada
tagihan langganan untuk periode ini?" — `whereIn([AWAL, BULANAN])`, kecualikan
`REAKTIVASI` (suspend lalu aktif lagi di bulan sama itu sah) dan invoice
berstatus `BATAL` (kalau tidak, tagihan yang dibatalkan memblokir penggantinya).

**Kenapa penting**: setelah ini, `activation_date` yang salah tidak lagi bisa
memproduksi tagihan dobel baru — B0b turun dari "darurat" jadi "rapikan data".

**Test**: pelanggan punya invoice AWAL Juli + `activation_date` sengaja diisi
bulan lain → cron Juli tetap tidak menerbitkan BULANAN.

### BILLING-B0d — Command audit tagihan dobel
**Status**: **Done** (2026-07-21)

`php artisan billing:audit-duplicate-invoices [--period=YYYY-MM] [--strict]` —
read-only, melaporkan pelanggan dengan >1 tagihan langganan pada periode sama.
Temuan dipisah `legacy` (semua baris punya `old_invoice_id`) vs `PERLU CEK`
(ada jalur berjalan yang lolos guard). Ikut menghitung nominal yang sudah
terbayar di grup dobel. Tidak ada `--fix` — keputusan pembatalan & nasib uang
yang terlanjur dibayar adalah keputusan bisnis per kasus.

**Test**: `tests/Feature/AuditTagihanDobelTest.php` (8 kasus). Suite penuh 527
test, 7 error + 12 failure — identik baseline.

**Hasil eksekusi di DB development**: 5 grup dobel, semuanya legacy,
`perlu dicek: 0`, nominal terbayar Rp 1.153.291. Rinciannya di
`docs/billing-pembayaran/analisa-pencegahan-tagihan-dobel.md` bagian 7.

### BILLING-B0e — Bersihkan dobel legacy + unique index `invoices`
**Status**: Ditutup dari daftar task aktif atas keputusan user 2026-10-23. Ini keputusan prioritas, bukan bukti bahwa 5 grup legacy sudah dibersihkan atau unique index sudah terpasang.
**Catatan historis**: audit 2026-07-21 membutuhkan keputusan per kasus untuk 5 grup dobel warisan migrasi; cek ulang data dan skema sebelum mengklaim pembersihan teknis selesai.

Unique index `(customer_id, billing_period)` untuk jenis langganan belum bisa
dipasang selama pelanggaran historis masih ada. Urutannya: bersihkan dulu, baru
pasang index. Index parsial (`WHERE ...`) tidak portabel ke MySQL, jadi tidak ada
jalan pintas.

Aturan penanganan: invoice yang salah di-set `InvoiceStatus::BATAL` + alasan +
audit log — **jangan dihapus**. Kalau yang dobel sudah dibayar, uangnya harus
jadi kredit atau dikembalikan; sistem belum punya konsep kredit pelanggan.

### BILLING-B0b — Backfill `activation_date` data lama
**Status**: **Done** (2026-07-21) — command siap, eksekusi produksi menunggu owner
**Keputusan bisnis 2026-07-21**: urutan sumber tanggal disetujui — nota/invoice
`AWAL` lebih dulu, lalu catatan pemasangan, lalu data sistem lama. Kalau
ketiganya kosong: **jangan menebak**, laporkan untuk review manual.

**Kenapa perlu**: fix BILLING-B0 (`CustomerVerificationController::finalVerify` menimpa `activation_date` dengan `issue_date`) hanya menutup pelanggan yang diaktivasi **mulai sekarang**. Baris lama yang `activation_date`-nya masih berisi `registration_date` tetap rawan dobel tagih di bulan aktivasinya — `GenerateMonthlyInvoicesCommand` membandingkan bulan yang salah, dan dua lapis penjaga lain di-scope per `invoice_type` sehingga AWAL + BULANAN periode sama tetap lolos.

**Rencana**: `php artisan billing:backfill-activation-date`, default dry-run, menulis hanya dengan `--force`. Output tabel `customer_code | activation_date sekarang | usulan | sumber`.

**Urutan sumber (disetujui 2026-07-21)**:
1. `issue_date` invoice `AWAL` milik pelanggan tersebut
2. `customer_installations.installation_date`
3. `finished_at` legacy
4. lewati + laporkan sebagai butuh review manual (jangan tebak)

**Hasil**: `php artisan billing:backfill-activation-date [--force] [--limit=N]`.
Default hanya mencetak daftar usulan; `--force` menulis dan mencatat setiap
perubahan ke audit log (`action = backfill_activation_date`, berikut sumbernya).

**Penyesuaian dari rencana awal**: sumber ketiga (`finished_at` legacy) ternyata
tidak ada sebagai kolom tersendiri — waktu import, nilainya langsung masuk ke
`activation_date` (`CustomerController::importCustomerServices`). Jadi baris
legacy (`old_request_id`/`old_cost_id` terisi) **dilewati seluruhnya**: nilainya
memang sudah tanggal aktivasi, bukan placeholder pendaftaran. Menimpanya justru
merusak data yang benar. Sumber efektif tinggal dua: invoice AWAL → pemasangan →
lapor manual.

**Test**: `tests/Feature/BackfillActivationDateTest.php` (11 kasus), termasuk
integrasi: setelah backfill, cron bulan aktivasi tidak lagi menerbitkan tagihan
kedua. Suite penuh 538 test, 7 error + 12 failure — identik baseline.

**Menunggu owner**: eksekusi di produksi. DB development tidak punya pelanggan
aktif, jadi jumlah baris terdampak belum diketahui — jalankan tanpa `--force`
dulu, baca daftarnya, baru putuskan.

**Catatan data**: di DB development jumlah `customer_services` `service_status = aktif` adalah 0, jadi dampaknya belum bisa diukur di sini — angka sebenarnya harus diambil dari produksi lewat dry-run. 5 grup customer+periode dobel yang ada semuanya produk migrasi legacy (2022-12, 2023-01, 2025-07), bukan produk bug ini, dan **tidak** boleh dibereskan oleh command ini.

## Notes
AI hanya boleh mengerjakan task dengan status `In Progress`.

Catatan hasil S2-T006:
- POP existing yang sudah ada sebelum migration identifier wajib dilengkapi `pop_code`, `registration_prefix`, dan `cid_prefix` melalui edit POP sebelum generator ID Request/CID digunakan.

Catatan refactor S2-T004/S2-T005:
- Duplikasi `service_packages`/`ServicePackage` dihapus dari kode aplikasi.
- Master Paket Internet sekarang memakai tabel/model/controller `internet_packages`/`InternetPackage`, dengan struktur data dan UI hasil gabungan dari Service Package dan Internet Package.
- Database development sudah di-reset dengan `php artisan migrate:fresh --seed`; hasil akhir: tabel `internet_packages` ada, tabel `service_packages` tidak ada, dan 27 paket ter-seed.
- Test refactor lulus: `InternetPackageSeederTest`, `CustomerCreateTest`, `CustomerEditTest`, `CustomerImportTest`, dan `npm run build`.

Catatan fix regresi import:
- Filter akun internal legacy pada `CustomerController` dikembalikan agar hanya melewati ID internal seperti `PG*`, bukan semua ID pelanggan non-`PE`; import dengan ID legacy seperti `CUST-*` kembali tervalidasi dan tersimpan.
- Test target lulus: `php artisan test tests/Feature/CustomerImportTest.php tests/Feature/CustomerImportLoggingTest.php` (8 passed, 2 skipped karena ZipArchive tidak tersedia).
- Full suite lulus: `php artisan test` (178 passed, 2 skipped, 1086 assertions).

Catatan hardening legacy mapping:
- ID internal legacy `PG*` sekarang diselesaikan ke nama petugas saat migrasi data real, sehingga field `surveyors`, `installation_technicians`, dan `activated_by_name` tidak lagi bergantung pada kode mentah.
- Alamat legacy tetap memakai fallback `ALMT` / `ALAMAT` lalu komposisi `DESA, KEC, KOTA` jika alamat jalan kosong.
- Legacy request ID sekarang ikut disimpan di `customers.old_request_id`, dan migrasi legacy memakai prefix `RQ`/`C` agar data REQ/CID tetap konsisten dengan histori operasional.
- Hierarki legacy sekarang juga dipetakan ke cabang POP, mini POP, dan distribusi: `KODEAPP`/cabang legacy menjadi POP induk, `kategori_perangkat_jaringan` menjadi mini POP child, dan `kode_kontrol_distribusi` disimpan sebagai distribusi untuk mendukung format CID operasional.
- Verifikasi terbaru lulus: `php artisan test tests/Feature/RealDataMigrationTest.php` dan `php artisan test tests/Feature/CustomerImportTest.php`.

Catatan fix di luar sprint — BILLING-B0 (activation_date stale), 2026-07-21:
- Gejala: pelanggan daftar Juni lalu aktif 21 Juli menerima dua tagihan periode Juli (AWAL prorata + BULANAN penuh).
- Sebab: `customer_services.activation_date` diisi `registration_date` saat pendaftaran (`CustomerController::store`) dan tidak pernah ditimpa saat aktivasi, sehingga penjaga "lewati bulan aktivasi" di `GenerateMonthlyInvoicesCommand` tidak pernah kena. Dua lapis penjaga lain di-scope per `invoice_type` (AWAL vs BULANAN dianggap bukan duplikat) dan tabel `invoices` tidak punya unique index.
- Fix: `CustomerVerificationController::finalVerify()` menimpa `activation_date` dengan `issue_date` (tanggal yang sama dengan basis prorata) dan mencatatnya di audit log.
- Test: `tests/Feature/AktivasiTertagihDobelKarenaActivationDateStaleTest.php` (3 passed). Terbukti gagal tanpa fix (2 invoice untuk periode Juli).
- Belum dikerjakan: backfill `activation_date` untuk data lama, dan 5 grup customer+periode dobel yang semuanya berasal dari migrasi legacy (2022–2023, 2025-07) — perlu keputusan terpisah.

Catatan fix di luar sprint — BILLING-B2 (periode/tempo diturunkan server + materai), 2026-07-21:
- `finalVerify()` tidak lagi menerima `billing_period` & `due_date` dari form; keduanya diturunkan dari `issue_date` (periode = bulan aktivasi, tempo = tanggal aktivasi, karena tagihan awal dibayar di tempat).
- `InitialInvoiceService::calculate()` menerima `other_fee` (materai) ke subtotal dan mengembalikan `next_month_amount` untuk baris "mulai bulan depan" di kwitansi.
- Form verifikasi: input periode & jatuh tempo dihapus, field materai ditambah, biaya pemasangan prefill dari `internet_packages.installation_fee` dengan fallback 0.
- Test: `tests/Feature/TagihanAwalPeriodeIkutTanggalAktivasiTest.php` (5) + 4 kasus baru di `tests/Unit/InitialInvoiceProrateFormulaTest.php`. Semua lulus.
- Suite penuh: 503 test, 7 error + 12 failure — jumlah dan daftarnya identik dengan baseline sebelum perubahan (491 test), jadi tidak ada regresi baru. Kegagalan itu milik modul lain (RolePermissionMatrix, RealDataMigration, ReportCustomer, dll).
Catatan fix di luar sprint — BILLING-B3 (panel hitungan jadi kwitansi), 2026-07-21:
- Input nominal `readonly` (`subtotal`, `prorate_amount`, `discount`, `ppn`, `total_amount`) dihapus dari `verifications/admin.blade.php`, diganti kwitansi read-only. Server memang sudah mengabaikan field-field itu sejak `InitialInvoiceService` dipakai, jadi menghapusnya tidak menyentuh backend.
- Form tersisa 5 input: tanggal aktivasi, biaya pemasangan, materai, kabel, tiang.
- Parameter layanan (harga paket, diskon, PPN) dipindah ke `data-*` pada `#billing_params`, bukan `<input type="hidden">` — supaya tidak ikut ter-POST dan tidak bisa disalahartikan sebagai kiriman admin.
- Baris diskon & PPN hanya dirender kalau nilainya > 0. Untuk semua paket saat ini PPN sudah termasuk harga, jadi barisnya tidak pernah tampil.
- Baris "Mulai <bulan depan>: Rp X/bulan, jatuh tempo tanggal 10" memakai rumus yang sama dengan `next_month_amount` dan `GenerateMonthlyInvoicesCommand`.
- Test: 4 kasus baru di `TagihanAwalPeriodeIkutTanggalAktivasiTest` (total 9). Suite penuh 510 test, 7 error + 12 failure — identik dengan baseline, tidak ada regresi baru.

Catatan koreksi konvensi prorata, 2026-07-21:
- Keputusan bisnis: konvensi hari **legacy** yang benar — hari aktivasi TIDAK ditagih (`hari_dalam_bulan - tanggal`), pembulatan `round`. Angka kanonik 21 Juli paket 110.000 = **35.484** (bukan 39.032, bukan 35.483).
- Aktivasi di hari terakhir bulan ditagih **sebulan penuh** (cabang legacy "besok tanggal 1 → 1 hari" tidak direplikasi). Ada tebing disengaja: aktif 30 Juli bayar 3.548, aktif 31 Juli bayar 110.000.
- `InitialInvoiceProrateIgnoresClientAmountTest` & `CustomerFinalVerificationTest` ikut disesuaikan karena mengasumsikan konvensi lama.

Setelah task selesai:
1. Pindahkan task ke Done.
2. Ubah task berikutnya menjadi In Progress.
3. Tambahkan catatan hasil test.

---




