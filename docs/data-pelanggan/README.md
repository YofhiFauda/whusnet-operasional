# Fitur Data Pelanggan

Fitur Data Pelanggan adalah modul utama untuk mengelola calon pelanggan dan pelanggan ISP. Modul ini mencakup pendaftaran pelanggan, antrean survey, verifikasi lapangan, pemasangan, hingga aktivasi dan import batch.

> **Usulan terbuka:** [analisa-identitas-pelanggan-person-uuid.md](analisa-identitas-pelanggan-person-uuid.md) — REQ ID bukan identitas orang (39 `customer_code` kembar lintas POP, 25 orang punya >1 RQ). Usulan layer `persons` + UUIDv7. Belum diimplementasi.

## File Terkait

| Bagian | File |
| --- | --- |
| Controller | `app/Http/Controllers/CustomerController.php`<br>`app/Http/Controllers/CustomerTerminatedController.php`<br>`app/Http/Controllers/CustomerFailedController.php`<br>`app/Http/Controllers/CustomerRegistrationController.php`<br>`app/Http/Controllers/CustomerSurveyController.php`<br>`app/Http/Controllers/CustomerVerificationController.php`<br>`app/Http/Controllers/CustomerInstallationController.php` |
| Trait daftar | `app/Http/Controllers/Concerns/RendersCustomerList.php` |
| Service | `app/Services/CustomerWorkflowService.php` |
| Model | `app/Models/Customer.php`<br>`app/Models/CustomerSurvey.php`<br>`app/Models/CustomerInstallation.php`<br>`app/Models/CustomerTechnicalDetail.php` |
| Daftar | `resources/views/customers/index.blade.php` (List Pelanggan)<br>`resources/views/customers/terminated.blade.php` (Pelanggan Putus)<br>`resources/views/customers/failed.blade.php` (Pelanggan Gagal)<br>`resources/views/customers/partials/_list_*.blade.php` (bagian bersama) |
| Antrean | `resources/views/surveys/queue.blade.php`<br>`resources/views/verifications/queue.blade.php` |
| Route | `routes/web.php` |

## Fungsi Utama

1. Menampilkan daftar pelanggan dengan pencarian dan filter.
2. Menambahkan pelanggan baru melalui multi-step form registrasi.
3. Mengelola antrean survey dan verifikasi secara real-time.
4. Memfasilitasi workflow status (survey, acc, pemasangan, verifikasi).
5. Menyimpan data teknis (perangkat, OLT, VLAN, speedtest) secara terstruktur.
6. Mengimport banyak pelanggan sekaligus.

## Relasi Model

| Relasi | Keterangan |
| --- | --- |
| `Customer belongsTo City/District/Village` | Wilayah lokasi pelanggan. |
| `Customer belongsTo InternetPackage` | Paket layanan yang dipilih. |
| `Customer belongsTo SubscriptionStatus` | Status workflow. |
| `Customer hasMany CustomerSurvey` | Histori / data survey pelanggan. |
| `Customer hasMany CustomerInstallation` | Histori / data pemasangan pelanggan. |
| `Customer hasOne CustomerTechnicalDetail` | Data perangkat (ONT, Router), FOP, OLT, VLAN. |

## Status Workflow Pelanggan

Urutan status pelanggan dalam alur Onboarding:

| Urutan | Code | Nama | Terminal | Keterangan |
| --- | --- | --- | --- | --- |
| 1 | `waiting_survey` | Waiting Survey | Tidak | Menunggu tim survey |
| 2 | `survey_in_progress` | Survey In Progress | Tidak | Sedang disurvey (Live Countdown) |
| 3 | `surveyed` | Surveyed | Tidak | Selesai survey, menunggu ACC |
| 4 | `waiting_installation`| Waiting Installation | Tidak | Menunggu jadwal pasang |
| 5 | `installation_in_progress` | Installation In Progress | Tidak | Sedang dipasang (Live Countdown) |
| 6 | `verification_admin` | Verification Admin | Tidak | Review perangkat & speedtest |
| 7 | `installed` | Installed | Tidak | Pemasangan selesai & valid |
| 8 | `active` | Active | Tidak | Siap ditagih (Layanan aktif) |

## Tab Detail Pelanggan

Halaman detail (`resources/views/customers/show.blade.php`) sekarang 15 tab:
Ringkasan, Identitas, Alamat, POP/Cabang, Survey, Pemasangan, Perangkat,
Paket & Layanan, Billing, Tagihan, Pembayaran, **Dokumen & Berkas**, Riwayat
Ticketing, Riwayat Perubahan, Detail Teknis Lama. Tiap tab punya
`tab-btn-<id>`/`tab-content-<id>` sendiri; pindah tab murni client-side
(`switchTab()`), tidak ada reload. Redirect dari aksi tulis bisa mendarat
langsung di tab tertentu lewat fragment URL `#<tab-id>` — lihat §12-13
di bawah.

## Perubahan Terbaru (2026-07-21)

Rangkuman lengkap + test regresi: `docs/ANALISA_BUG_LIST_PELANGGAN_DAN_MIGRASI_REQ_ID.md`.

### 1. Visibilitas daftar per grup status (`Concerns\RendersCustomerList`)

Daftar default hanya menampilkan `active`+`suspended`. Status workflow lain terlihat lewat
tab `?status_group=...` (`survey`, `verification`) atau — untuk `failed`/`terminated` — lewat
halaman & route sendiri (lihat §4). Peta grup **wajib menutup seluruh pipeline** — kalau ada status
yang tidak terpetakan, pelanggan di status itu lenyap dari semua daftar (mirip aturan "tiap
`TaskStatus` wajib punya `TicketBucket`"). Peta sekarang:

| `status_group` | Status yang tercakup |
| --- | --- |
| `survey` | `waiting_survey`, `survey_in_progress`, `surveyed`, `waiting_acc` |
| `verification` | `waiting_installation`, `installation_in_progress`, `installed`, `verification_admin`, `revision_installation` |
| `failed` | `rejected` (+ legacy `failed`/`gagal`) |
| `terminated` | `terminated` (+ legacy `putus`) |
| _(default)_ | `active`, `suspended` |

> **Aturan:** menambah state baru di `WorkflowTransition` → wajib update `match()` di
> `RendersCustomerList::renderCustomerList()`.

### 2. Filter mempertahankan konteks tab (`customers/partials/_list_filters.blade.php`)

Form filter (`GET`, action `url()->current()`) membawa hidden input `status_group` & `status` bila
ada nilainya. Tanpa ini, "Cari" dari grup `survey`/`verification` kehilangan konteks dan jatuh ke
daftar default. Halaman Putus/Gagal sudah aman lewat route sendiri, tapi hidden input tetap ada
karena partial-nya dipakai bertiga. Regresi: `CustomerListFilterKeepsStatusGroupTest`.

### 3. Redirect setelah registrasi → halaman Detail

`store()` mengarahkan ke `customers.show` (bukan `customers.index`) — konsisten dengan update/ticket/
task, dan mendaratkan user di record baru untuk lanjut workflow. Import massal tetap ke daftar
(list-oriented). Pola & visualisasi PRG lengkap: **[`docs/PRG_REDIRECT_CONVENTION.md`](../PRG_REDIRECT_CONVENTION.md)**.

## Perubahan Terbaru (2026-08-12)

### 4. Pelanggan Gagal & Pelanggan Putus: route, permission, controller, DAN view sendiri

Tiga halaman daftar, tiga berkas Blade — bukan lagi satu `index.blade.php` 2.178 baris dengan
cabang `@if($statusGroup === 'failed') … @elseif('terminated')` di tengahnya.

| Halaman | Route | Permission | Controller | View |
| --- | --- | --- | --- | --- |
| List Pelanggan | `customers.index` | `customers.view` | `CustomerController::index()` | `customers/index.blade.php` |
| Pelanggan Putus | `customers.terminated` | `customers.terminated.view` | `CustomerTerminatedController` | `customers/terminated.blade.php` |
| Pelanggan Gagal | `customers.failed` | `customers.failed.view` | `CustomerFailedController` | `customers/failed.blade.php` |

Bagian yang identik di ketiganya hidup di `resources/views/customers/partials/`:
`_list_styles`, `_list_header`, `_list_stats`, `_list_filters`, `_list_pagination`,
`_list_density_script`.

Query/filter/pagination pindah dari `CustomerController` ke trait
`app/Http/Controllers/Concerns/RendersCustomerList.php`. Dua controller arsip sekarang
`extends Controller` (bukan `extends CustomerController`) — berhenti mewarisi method tulis
pelanggan yang bukan urusannya. Rincian signature: `docs/rbac/customer-permission-hierarchy.md`.

**Aturan:** jangan gabungkan lagi ketiga view. Grup `failed`/`terminated` dikunci dari controller
(argumen `$forcedStatusGroup`), jadi `$statusGroup` tidak boleh jadi cabang tampilan di Blade —
itu bikin dua sumber kebenaran. Penjaga: `CustomerListSeparateViewsTest`.

Ikut diperbaiki: form pemilih jumlah baris di footer pagination dulu `action="/customers"` hardcode,
sehingga mengubah "Baris" dari halaman Putus/Gagal melempar user balik ke List Pelanggan. Sekarang
`url()->current()`.

## Perubahan Terbaru (2026-09-14) — Edit Pelanggan (`customers.edit`/`.update`)

Halaman `/customers/{id}/edit` dirombak total dari wizard 5-step lama (skin
lawas, field campur aduk) jadi 7-step, mengikuti skin desain terbaru
(`x-ui.icon`, `max-w-6xl` naked header, mobile+desktop stepper) yang sudah
lebih dulu dipakai Registrasi (`customers/create.blade.php`), Laporan Survey,
dan Laporan Pemasangan. Step: **1 Identitas → 2 Alamat & Lokasi → 3 POP &
Distribusi → 4 Dokumen → 5 Layanan & Paket → 6 Referral → 7 Parameter Teknis**
(dulu 1 step "Data Diri & Wilayah" isinya identitas+alamat+POP dicampur).

**Field yang harus diketahui sebelum menyentuh halaman ini lagi:**

1. **Diskon Promosi & PPN prefill dari `customer_services`, BUKAN dari kolom
   `customers.discount_amount`/`tax_percent`.** Dua kolom `customers` itu cuma
   snapshot registrasi, gampang menyimpang dari `customer_services` (sumber
   kebenaran billing sungguhan — sama seperti `show.blade.php` baca, lihat
   `docs/billing-pembayaran/perbandingan-tagihan-awal-vs-bulanan-legacy.md`
   §6.3). Fallback ke kolom `customers` cuma kalau `customer_services` belum
   ada baris sama sekali. **Jangan balik ke baca `customers.tax_percent`
   langsung** — itu bug yang baru diperbaiki (kasus CID C1X4ARQ000004).
2. **NPWP & Jenis Kontrak** — dua field yang dari awal ADA di form Registrasi
   tapi TIDAK PERNAH divalidasi (`CustomerRegistrationRequest`), jadi kekirim
   percuma. Sekarang divalidasi di Registrasi maupun Edit: `npwp` → kolom
   `customers.npwp`, `jenis_kontrak` (sewa/beli) → `customer_services.contract_type`.
3. **Step 7 "Parameter Teknis" nulis ke DUA tabel** — field ringan lama
   (`customers.ont_sn/odp_code/olt_code/vlan_id`, sudah **dihapus dari UI**
   2026-09-14 atas keputusan produk, kolomnya sendiri TIDAK dihapus, cuma
   validasinya dicabut dari `update()` biar gak diam-diam ke-null-kan) VS
   detail terstruktur (`customer_devices`/`customer_technical_details`) yang
   field-nya identik dengan Laporan Pemasangan. Edit Pelanggan sekarang jadi
   **penulis kedua** ke dua tabel itu (selain `CustomerInstallationController`)
   — sadar risikonya, detail di [`../customer-lifecycle/business-logic.md`
   §6](../customer-lifecycle/business-logic.md#6-tahap-4--pemasangan-customerinstallationcontroller).
4. **`status` (workflow) TIDAK BISA lagi diubah dari Edit Pelanggan** — field
   dicabut dari tampilan (keputusan produk 2026-09-14), dikirim sebagai hidden
   input berisi nilai sekarang (validasi server masih `required`, dipakai
   hitung ulang CID). Transisi status tetap lewat flow masing-masing
   (survey/pemasangan/verifikasi/dll, lihat §1-§8 di
   `../customer-lifecycle/business-logic.md`).

5. **Step 3 "POP & Distribusi" — dropdown berantai POP → Mini POP →
   Distribusi (ADHOC-104/109/107).** Mini POP & Distribusi di-scope ke Cabang
   dalam scope user, difilter di klien lewat `data-pop-id`/`data-mini-pop-id`
   (script inline di Blade, bukan Alpine), dan divalidasi ulang di `update()`
   dengan aturan satu sumber `NetworkAssignmentService` (sama dengan modal).
   Aturan final:
   - Mini POP & Distribusi **cuma ditulis kalau Cabang ikut dipindah** (rule
     `exclude`); Edit data lain tidak menyentuhnya — distribusi legacy yang
     menempel ke Cabang (hasil migrasi) tetap utuh.
   - Terkunci (`disabled` + ditolak server) kalau pelanggan pra-pemasangan
     **atau** user tidak punya `customers.detail.installation.validate`
     (`CustomerController::networkLockReason()`). User tanpa izin tetap boleh
     pindah Cabang; jaringan cabang lama dilepas.
   - Pindah Cabang ditolak selama ada piutang / tagihan yang sudah dicicil
     (`CustomerRelocationService`); form menampilkan jumlahnya, atau tagihan
     bulan berjalan yang akan ikut pindah. Pindah POP: lihat
     [`../master/pop/business-logic.md` §7a](../master/pop/business-logic.md#7a-pindah-pop-adhoc-104--adhoc-107-final-2026-09-29).
6. **CID tidak lagi dihitung controller** — `CustomerObserver::updating()`
   membuatnya ulang lewat `CustomerCidService` kalau POP/Mini POP/Distribusi
   berubah atau CID kosong, dan perubahannya masuk audit log. Edit data lain
   tidak mengubah CID (dulu 43 pelanggan dev berganti CID tiap disimpan).
   PPPoE tidak diubah otomatis; Detail & Quick Hub memberi peringatan kalau
   tidak cocok dengan CID.
7. **Step 7 menampilkan data perangkat yang SAMA dengan Detail Pelanggan
   (ADHOC-116, 2026-09-29).** Dulu field perangkat Edit cuma membaca
   `customer_devices`, sementara tab Perangkat di Detail membaca urutan
   cadangan Gudang → `customer_devices` → `customer_technical_details` →
   kolom lama `customers` (`ont_sn`/`vlan_id`/`odp_code`). Akibatnya SN
   pelanggan migrasi (mis. Siti Juariyah `ZTEGC7DD8857`) tampil di Detail tapi
   kosong di Edit — 1.681 pelanggan dev. Sekarang keduanya memakai satu
   sumber, `CustomerDeviceProfileService` (`resolve()` untuk Detail,
   `editPrefill()` untuk Edit). Aturan (keputusan user opsi A):
   - Nilai cadangan diisi ke field; saat disimpan masuk ke `customer_devices`
     / `customer_technical_details`. Kolom lama tidak dihapus. Detail tetap
     mendahulukan Inventori Gudang.
   - Nilai cadangan yang tidak lolos validasi Edit TIDAK diisi (supaya simpan
     tidak tertolak di field yang tidak disentuh admin) — ditampilkan sebagai
     keterangan "Data lama …". MAC yang cuma beda cara tulis (`-`, huruf kecil,
     tanpa pemisah) dirapikan ke `AA:BB:CC:DD:EE:FF`.
   - Jenis Perangkat: diturunkan seperti Detail (tipe koneksi KABEL/fiber →
     ONT, wireless → Router); kalau tidak bisa diturunkan tapi ada data
     perangkat, "Lainnya". Server tidak pernah menulis `device_type` kosong
     (kolom NOT NULL — dulu memilih "Belum diisi" pada perangkat yang ada =
     error 500): jenis lama dipertahankan, perangkat baru jadi "Lainnya".
   - Keterangan "Nomor OLT dipakai generator CID" dibetulkan — sejak
     ADHOC-107 `olt_number` tidak lagi dipakai membentuk CID.
8. **SN perangkat divalidasi dan disinkronkan (2026-10-31).** Dulu
   `customer_devices.serial_number` hanya `nullable string` — dua pelanggan
   bisa memegang modem yang sama, dan Edit hanya menulis satu dari tiga salinan
   SN. Sekarang `CustomerDeviceSerialGuard` (service baca-saja) dipanggil
   `CustomerController::update()` sebelum upload file. SN dinormalisasi
   (`trim` + huruf besar) lalu dibandingkan **hanya kalau SN berubah** dari nilai
   efektif/tersimpan — duplikat legacy lama tidak memblokir edit field lain.
   - **Ditolak:** SN sudah di `customer_devices` pelanggan lain; serial Gudang
     `installed` di pelanggan lain; SN yang sama dengan **perangkat tambahan**
     (milik siapa pun, termasuk pelanggan ini) atau AP/STB Gudang terpasang;
     pelanggan yang perangkat utamanya dikelola Gudang (serial `installed`) tapi
     SN diganti dari Edit — `resolve()` mendahulukan serial Gudang, jadi SN
     yang diketik tidak akan pernah tampil. Ganti lewat Penggantian Modem/retur.
   - **Peringatan saja (flash `warning`, digabung dengan peringatan kelengkapan
     data):** SN tercatat di Gudang dengan status lain. Stok Gudang **tidak**
     berubah oleh Edit.
   - **Sinkron:** bila field `serial_number` dikirim, `customers.ont_sn` dan
     `customer_technical_details.router_or_ont_serial` ikut ditulis dalam
     transaksi yang sama (dikosongkan → ketiganya dikosongkan). Baris detail
     teknis tidak dibuat baru. Field tidak dikirim = tidak disentuh.
   - **Pengecualian sadar dari POP scope:** pencarian pemegang SN lintas cabang
     (untuk mendeteksi tabrakan global); yang muncul di pesan hanya ID + nama.
   - Arah sebaliknya: modal "Tambah Perangkat Tambahan" di Detail memakai
     `checkAdditional()` — menolak SN yang sudah jadi perangkat utama siapa pun,
     perangkat tambahan aktif, atau serial Gudang terpasang; SN stok Gudang hanya
     peringatan; SN baris `ditarik` boleh dipakai lagi. Penolakan dikirim sebagai
     flash `error` karena modal tidak punya tempat menampilkan error per field.
   - Rancangan & keputusan: `docs/superpowers/specs/2026-10-31-validasi-sn-perangkat-pelanggan-design.md`.
   - Perangkat tambahan (AP/STB) pelanggan legacy: dicatat teks bebas
     (`Tanpa Stok`) lewat modal tadi; boleh diganti lewat Laporan Maintenance/C-REQ
     tanpa retur stok — lihat `docs/task-teknisi/business-logic.md` §7c.

Test: `tests/Feature/CustomerEditSerialNumberTest.php`, `tests/Feature/CustomerAdditionalDeviceTest.php`, `tests/Feature/CustomerEditTest.php`, `tests/Feature/CustomerRegistrationTest.php`, `tests/Feature/CustomerPindahPopResetMiniPopTest.php`, `tests/Feature/CustomerEditJaringanButuhIzinValidasiTest.php`, `tests/Feature/CustomerEditDistribusiLegacyTidakHilangTest.php`, `tests/Feature/CidSatuRumusEditModalApiTest.php`, `tests/Feature/PindahPopDitolakSelamaAdaPiutangTest.php`, `tests/Feature/EditPelangganMenampilkanDataPerangkatLamaTest.php`, `tests/Feature/CustomerDistributionEditTest.php`.

## Perubahan Terbaru (2026-12-05) — Tab Dokumen & Berkas: duplikasi foto + redirect FAB

1. **Duplikasi read-only foto lapangan ke Tab Berkas.** Tab "Dokumen & Berkas"
   sekarang juga menampilkan foto ODP, foto rumah (dari survey terakhir),
   foto pemasangan lapangan, foto TTD pelanggan (dari installation terakhir),
   dan foto bukti speedtest (`customerTechnicalDetail`) — card
   img+link "Lihat Full Resolusi", sama seperti di Tab Survey/Pemasangan
   asalnya. Bukan kolom/tabel baru: sumber datanya tetap survey/installation
   terakhir yang sama dipakai Tab Ringkasan. 3 kondisi per kartu: ada foto,
   path tersimpan tapi file hilang di disk ("FILE TIDAK ADA"), atau belum
   diunggah. Permission tetap `customers.detail.documents.view` (gerbang
   seluruh tab) — pelanggan tanpa survey/installation sama sekali cukup
   lihat placeholder "Belum diunggah" di kelima kartu, tidak crash.
2. **Upload dokumen (FAB "Upload Dokumen Baru") redirect balik ke Tab Berkas**,
   bukan selalu Tab Ringkasan. `RedirectsToCustomer::redirectToCustomer()`
   terima parameter `$fragment` opsional (`?#dokumen`) yang nempel ke URL
   `customers.show` — hanya berlaku di jalur sukses (actor punya
   `customers.detail.view`); fallback `redirect()->back()` tidak kebawa
   fragment karena tidak ada tab sama sekali di halaman itu. Dibaca lewat
   router hash generik baru di `show.blade.php` (`x-init` baca
   `window.location.hash`, panggil `switchTab()` kalau panel DAN tombol
   tabnya ada) — pola bisa dipakai aksi tulis lain yang mau mendarat di tab
   spesifik, tidak khusus dokumen.
3. **Bug ditemukan & dibenahi sekaligus: Detail Pelanggan 500 kalau pelanggan
   punya ≥ 2 baris survey atau ≥ 2 baris installation.**
   `_survey.blade.php`/`_installation.blade.php` loop pakai relasi sebagai
   METHOD (`$customer->surveys()->latest()->get()`) — query baru yang
   modelnya TIDAK ikut bawa eager-load nested (`technician.role`,
   `surveyor2`/`surveyor3`, `technician2`/`technician3`, `fop`) yang sudah
   dipasang `CustomerController::show()`. Akses `$survey->technician` dkk di
   baris hasil query baru itu nge-throw `LazyLoadingViolationException`
   begitu ≥ 2 baris (riwayat revisi survey/pemasangan, bukan kasus langka).
   Fix: kedua partial sekarang pakai PROPERTI `$customer->surveys`/
   `$customer->installations` (koleksi yang sudah di-load),
   `sortByDesc('id')` biar konsisten sama cara Ringkasan pilih "terbaru".
   Ketambahan eager load `surveys.fop`/`installations.fop` yang kepakai
   partial tapi belum ter-load sama sekali. `_installation.blade.php` juga
   dipakai `customers.fieldwork` (`CustomerFieldworkController`) yang
   eager-load bedanya — jadi "terbaru"-nya dihitung lokal dari properti di
   situ, **bukan** reuse variabel `$latestInstallation` milik Detail
   Pelanggan.

Test: `tests/Feature/CustomerDocumentTest.php`,
`tests/Feature/CustomerDetailMultiSurveyInstallationCrashTest.php`.

