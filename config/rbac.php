<?php

use App\Enums\ActionCode;

return [
    /*
    |--------------------------------------------------------------------------
    | Allowed Actions Per Feature
    |--------------------------------------------------------------------------
    |
    | Pemetaan ini digunakan oleh PermissionGeneratorService untuk membuat
    | permission secara dinamis berdasarkan kombinasi Feature dan Action
    | yang valid. Format permission nantinya adalah: {feature_code}.{action_code}
    |
    */

    /*
    |--------------------------------------------------------------------------
    | Protected Roles (Tidak Dapat Dihapus Siapapun)
    |--------------------------------------------------------------------------
    |
    | Role dalam daftar ini tidak dapat dihapus dari sistem, bahkan oleh Owner
    | sekalipun. Ini adalah role inti sistem yang keberadaannya wajib.
    |
    */
    'protected_roles' => ['owner'],

    'allowed_actions' => [
        'manuals' => [
            ActionCode::CREATE->value,
            ActionCode::UPDATE->value,
            ActionCode::PUBLISH->value,
        ],
        'dashboard' => [ActionCode::VIEW->value],

        'master_wilayah' => [
            ActionCode::VIEW->value,
            ActionCode::CREATE->value,
            ActionCode::UPDATE->value,
            ActionCode::DELETE->value,
        ],

        'master_distribusi' => [
            ActionCode::VIEW->value,
            ActionCode::CREATE->value,
            ActionCode::UPDATE->value,
            ActionCode::DELETE->value,
        ],

        'master_status_pelanggan' => [
            ActionCode::VIEW->value,
            ActionCode::CREATE->value,
            ActionCode::UPDATE->value,
            ActionCode::DELETE->value,
        ],

        'pops' => [
            ActionCode::VIEW->value,
            ActionCode::CREATE->value,
            ActionCode::UPDATE->value,
            ActionCode::DELETE->value,
        ],

        'master_network_node_types' => [
            ActionCode::VIEW->value,
            ActionCode::CREATE->value,
            ActionCode::UPDATE->value,
            ActionCode::DELETE->value,
        ],

        'users' => [
            ActionCode::VIEW->value,
            ActionCode::CREATE->value,
            ActionCode::UPDATE->value,
            ActionCode::DELETE->value,
        ],

        'roles' => [
            ActionCode::VIEW->value,
            ActionCode::CREATE->value,
            ActionCode::UPDATE->value,
            ActionCode::DELETE->value,
        ],

        'packages' => [
            ActionCode::VIEW->value,
            ActionCode::CREATE->value,
            ActionCode::UPDATE->value,
            ActionCode::DELETE->value,
        ],

        'customers' => [
            ActionCode::VIEW->value,
            ActionCode::CREATE->value,
            ActionCode::UPDATE->value,
            ActionCode::DELETE->value,
            // Terminasi langganan — sebelumnya numpang di customers.update
            // (CustomerTerminationController gak punya guard permission sama
            // sekali), jadi role mana pun yang bisa edit field pelanggan biasa
            // (Helpdesk/Sales) otomatis bisa putus langganan juga. Aksi
            // destruktif/service-impacting, wajib permission sendiri — pola
            // sama kayak customers.detail.devices.retrieve.
            ActionCode::DEACTIVATE->value,
            // Isolir/aktivasi-kembali layanan — sebelumnya numpang
            // customers.update juga (CustomerController::toggleSuspend gak
            // punya guard sendiri), jadi role yang cuma bisa edit field
            // pelanggan biasa (Sales) otomatis bisa isolir pelanggan.
            // Permission sendiri, TIDAK numpang Edit (2026-11-10).
            ActionCode::ISOLIR->value,
        ],

        'customers.import' => [
            ActionCode::VIEW->value,
            ActionCode::IMPORT->value,
        ],

        'customers.detail' => [
            ActionCode::VIEW->value,
        ],

        // List Pelanggan Putus & List Pelanggan Gagal — sebelumnya numpang
        // customers.view yang sama persis dengan List Data Pelanggan biasa
        // (cuma beda query param status_group), jadi gak bisa di-toggle
        // independen lewat Role Matrix. Sekarang masing-masing halaman
        // (route + controller sendiri) punya permission sendiri.
        'customers.terminated' => [
            ActionCode::VIEW->value,
        ],

        'customers.failed' => [
            ActionCode::VIEW->value,
        ],

        // List Pelanggan Isolir (docs/plan/rancangan-list-isolir.md) — antrean
        // pelanggan yang akan diisolir (tunggakan periode lalu + tanda
        // manual). CREATE/DELETE di sini cuma mengelola ANTREAN (tandai/
        // batalkan manual) — eksekusi isolir-nya sendiri tetap digerbangi
        // `customers.isolir` yang sudah ada, dipakai dari List Pelanggan
        // & Quick Hub.
        'customers.isolir_queue' => [
            ActionCode::VIEW->value,
            ActionCode::CREATE->value,
            ActionCode::DELETE->value,
        ],

        // Klaim Bayar NOC (2026-11-30, docs/superpowers/specs/2026-11-30-
        // klaim-bayar-noc-isolir-design.md) — NOC mencatat pembayaran
        // pelanggan isolir di luar jam kerja admin (CREATE), admin
        // memverifikasi (APPROVE = setujui DAN tolak, satu ability).
        // Terpisah dari payments.create: role yang wajib lewat verifikasi
        // ditentukan Role Matrix, bukan kode.
        'customers.isolir_payment_claims' => [
            ActionCode::VIEW->value,
            ActionCode::CREATE->value,
            ActionCode::APPROVE->value,
        ],

        // Request Upgrade/Downgrade paket (2026-11-30) — CS mengajukan
        // (CREATE), NOC mengeksekusi (APPROVE = eksekusi DAN tolak, satu
        // ability, pola isolir_payment_claims), pengaju membatalkan (CANCEL).
        // Terpisah dari `customers.detail.packages.change` (ganti paket
        // langsung tanpa antrean).
        'customers.package_change_requests' => [
            ActionCode::VIEW->value,
            ActionCode::CREATE->value,
            ActionCode::APPROVE->value,
            ActionCode::CANCEL->value,
        ],

        // Skip Survey saat Registrasi — Sales input data survey langsung,
        // pelanggan lompat ke antrean ACC Admin. Sempit & terpisah dari
        // customers.create biasa (lihat ActionCode::SKIP_SURVEY).
        // + Bypass Pelanggan (2026-11-15): pelanggan legacy terlewat migrasi
        // langsung aktif dari form registrasi, halaman sendiri `/bypass`
        // (lihat ActionCode::BYPASS).
        'customers.registration' => [
            ActionCode::SKIP_SURVEY->value,
            ActionCode::BYPASS->value,
        ],

        'customers.detail.identity' => [
            ActionCode::VIEW->value,
            ActionCode::UPDATE->value,
        ],

        'customers.detail.address' => [
            ActionCode::VIEW->value,
            ActionCode::UPDATE->value,
        ],

        'customers.detail.packages' => [
            ActionCode::VIEW->value,
            ActionCode::UPDATE->value,
            ActionCode::CHANGE->value,
        ],

        'customers.detail.survey' => [
            ActionCode::VIEW->value,
            ActionCode::UPDATE->value,
            ActionCode::VALIDATE->value,
            ActionCode::REJECT->value,
        ],

        'customers.detail.installation' => [
            ActionCode::VIEW->value,
            ActionCode::UPDATE->value,
            ActionCode::VALIDATE->value,
            ActionCode::ACTIVATE->value,
            ActionCode::REJECT->value,
        ],

        // Koreksi Tanggal Tahapan (ADHOC-342) — mengubah tanggal 5 tahap
        // Ringkasan Waktu (registrasi, survey, review admin, pemasangan,
        // aktivasi) untuk menyamakan data legacy dengan data resmi. Sengaja
        // permission sendiri, bukan numpang customers.detail.identity.update:
        // tanggal aktivasi ikut dipakai billing (lewati bulan aktivasi,
        // denda putus < 1 tahun), jadi aksesnya harus bisa dicabut terpisah.
        'customers.detail.timeline' => [
            ActionCode::UPDATE->value,
        ],

        'customers.detail.devices' => [
            ActionCode::VIEW->value,
            ActionCode::UPDATE->value,
            ActionCode::VIEW_SENSITIVE->value,
            ActionCode::UPDATE_SENSITIVE->value,
            ActionCode::RETRIEVE->value,
        ],

        'customers.detail.documents' => [
            ActionCode::VIEW->value,
            ActionCode::UPLOAD->value,
            ActionCode::DOWNLOAD->value,
            ActionCode::DELETE->value,
        ],

        // QR pelanggan (docs/plan/qr-code/rancangan-qr-pelanggan-final.md
        // §5, §10 Fase 1). `cancel` = "cabut token", bukan `manage` — bukan
        // ActionCode yang valid di repo ini.
        'customers.qr' => [
            ActionCode::VIEW->value,
            ActionCode::CREATE->value,
            ActionCode::CANCEL->value,
            ActionCode::PRINT->value,
        ],

        // Absen teknisi via QR (Fase 3) — diseed sekarang biar matrix role
        // sudah siap dipakai begitu Fase 3 mulai, TANPA route/enforcement
        // aktif apa pun di Fase 1 ini. `attendance` bukan action code yang
        // valid — pakai `create` (§5).
        'tasks.qr_attendance' => [
            ActionCode::CREATE->value,
        ],

        // Scan QR Internal (staf) — 2026-08-27, resources/js/qr-scan.js.
        // Cuma `.view` (buka halaman + pakai kamera) — bukan aksi CRUD.
        'qr_scan' => [
            ActionCode::VIEW->value,
        ],

        // Create tiket via QR → Portal (2026-08-29, docs/plan/qr-code/
        // analisa-unifikasi-qr-staff-portal.md §1.4). TERPISAH dari
        // `tickets.create` dashboard — channel Portal pakai token one-shot,
        // risikonya beda. Role ber-`tickets.*` (helpdesk/noc/fop) sudah
        // lolos otomatis lewat feature wildcard, tidak perlu baris tambahan.
        'tickets.qr' => [
            ActionCode::CREATE->value,
        ],

        // Catat pembayaran via QR → Portal (2026-08-29). TERPISAH dari
        // `kolektor.pay` dashboard, sama alasan seperti `tickets.qr` di
        // atas. Role `kolektor` TIDAK punya wildcard `kolektor.*` (sengaja),
        // jadi permission ini wajib ditambah eksplisit di RolePermissionSeeder.
        'kolektor.qr' => [
            ActionCode::PAY->value,
        ],

        'invoices' => [
            ActionCode::VIEW->value,
            ActionCode::CREATE->value,
            ActionCode::UPDATE->value,
            ActionCode::DELETE->value,
            ActionCode::PRINT->value,
            // Hapus buku piutang → Tak Tertagih (ADHOC-90). Mengubah angka
            // Laporan Bulanan Admin Collector, jadi bukan bagian `update`.
            ActionCode::APPROVE->value,
        ],

        'payments' => [
            ActionCode::VIEW->value,
            ActionCode::CREATE->value,
            ActionCode::UPDATE->value,
            ActionCode::DELETE->value,
            ActionCode::VALIDATE->value,
            ActionCode::APPROVE->value,
            ActionCode::REJECT->value,
        ],

        // Worklist Kolektor — halaman kerja kolektor sendiri.
        //
        // VIEW: baca pelanggan yang ter-assign ke dirinya (bukan
        // `customers.view` penuh).
        // PAY: mencatat pembayaran dari worklist-nya sendiri. Kolektor TETAP
        // TIDAK diberi `payments.create` — itu kewenangan bayar invoice mana
        // pun; `kolektor.pay` cuma invoice pelanggan miliknya, lewat rute yang
        // memaksa `collector_id = auth()->id()`.
        //
        // Merevisi §B-8 no. 4 dokumen lama ("kolektor tak boleh input
        // pembayaran") — lihat docs/plan/kolektor/analisa-alur-kolektor-2.0.md §8.
        'kolektor' => [
            ActionCode::VIEW->value,
            ActionCode::PAY->value,
            // Menyetorkan hasil tagihan ke admin (Fase 2). Terpisah dari PAY
            // supaya hak memegang kas bisa dicabut tanpa mencabut hak menagih.
            ActionCode::DEPOSIT->value,
            // Mencatat kunjungan tanpa hasil (Fase 3). Diberikan bersama VIEW —
            // mencabutnya berarti mematikan satu-satunya kontrol anti-fraud
            // modul ini, jadi jangan dilepas tanpa alasan kuat.
            ActionCode::VISIT->value,
        ],

        // Worksheet Admin — halaman admin untuk mengelola kolektor: daftar
        // kolektor, assign/lepas pelanggan, dan (Fase 2) cross check setoran.
        // Feature SENDIRI, bukan numpang `customers.update`/`payments.create`:
        // halaman ini punya audiens & kewenangan yang beda dari dua-duanya,
        // dan harus bisa dimatikan per-role tanpa mencabut hak edit pelanggan
        // atau hak bayar di halaman Tagihan.
        //
        // docs/plan/kolektor/analisa-alur-kolektor-2.0.md §9, §14.1.
        'collector_worksheet' => [
            ActionCode::VIEW->value,
            ActionCode::ASSIGN->value,
            // Cross check & tutup setoran. Pakai VALIDATE yang sudah ada —
            // konsisten dengan `payments.validate`; jangan bikin action
            // `verify` baru yang artinya sama persis.
            ActionCode::VALIDATE->value,
            // Hapus buku selisih = titik kerugian diakui. Permission SENDIRI,
            // sengaja TIDAK diberikan ke `admin` di RolePermissionSeeder —
            // admin yang memverifikasi tak boleh sekaligus menutup kerugian
            // yang dia temukan sendiri. Owner lolos lewat wildcard `*`.
            ActionCode::APPROVE->value,
            // Kwitansi (Fase 4). Cetak & upload dipisah dari VALIDATE karena
            // ini sumbu DOKUMEN, bukan sumbu kas: staf yang mengurus arsip
            // kwitansi tak otomatis berwenang menutup setoran, dan sebaliknya.
            ActionCode::PRINT->value,
            ActionCode::UPLOAD->value,
            // Admin menyetorkan SELURUH saldo kolektor ke dirinya sendiri —
            // khusus kolektor yang tak bisa mengakses Worklist-nya sendiri
            // (HP rusak, cuti mendadak). Pakai action DEPOSIT yang sudah ada
            // (`kolektor.deposit`), konsisten artinya: "menyerahkan hasil
            // tagihan", cuma pelakunya berbeda. Permission SENDIRI, terpisah
            // dari VALIDATE — supaya hak "setor atas nama" bisa dicabut tanpa
            // ikut mencabut hak cross check & verifikasi setoran.
            ActionCode::DEPOSIT->value,
        ],

        // Worksheet Agent — halaman KOLEKTOR atas agent-agentnya
        // (docs/plan/kolektor/rancangan-agent-penagih.md §8).
        'agent_worksheet' => [
            ActionCode::VIEW->value,
            // Assign / lepas pelanggan ke agent. Admin juga dapat — cadangan
            // kalau kolektornya bingung mengoperasikan (keputusan user U5).
            ActionCode::ASSIGN->value,
            // Kolektor menghitung uang fisik setoran agent. Siapa yang boleh
            // memverifikasi setoran MANA ditegakkan CollectorDepositService,
            // bukan permission ini.
            ActionCode::VALIDATE->value,
            // Hapus buku kurang setor AGENT — admin + Owner (keputusan user
            // 2026-12-07), SENGAJA tidak untuk kolektor: yang menemukan
            // selisih tak boleh sekaligus menutup kerugiannya.
            ActionCode::APPROVE->value,
        ],

        // Setoran Kas Admin — uang kolektor yang sudah diverifikasi + tunai
        // yang diterima di loket, diteruskan ke owner/bank.
        // docs/plan/kolektor/analisa-setoran-kas-admin.md §4.5.
        'cash_deposit' => [
            ActionCode::VIEW->value,
            // Menyetorkan saldo kas sendiri. Terpisah dari VIEW supaya hak
            // memegang kas bisa dicabut tanpa mencabut hak membaca posisinya.
            ActionCode::CREATE->value,
            // Memeriksa & menutup setoran kas orang lain — Owner & atasan.
            // Pakai VALIDATE yang sudah ada, konsisten dengan
            // `collector_worksheet.validate`.
            ActionCode::VALIDATE->value,
            // Menutup selisih kas (kerugian ATAU kelebihan diakui). Permission
            // sendiri, sengaja TIDAK diberikan bersama VALIDATE — pemeriksa
            // tak boleh sekaligus menutup selisih yang dia temukan sendiri.
            ActionCode::APPROVE->value,
        ],

        'reports' => [
            ActionCode::VIEW->value,
            ActionCode::EXPORT->value,
            ActionCode::PRINT->value,
        ],

        // Laporan Bulanan Admin Collector (ADHOC-90). Tidak ada APPROVE/CANCEL
        // lagi: tutup buku otomatis saat bulan berganti & kuncinya permanen
        // (`billing:close-period`, App\Support\BookPeriod).
        'collector_report' => [
            ActionCode::VIEW->value,
            ActionCode::EXPORT->value,
        ],

        // Laporan Bayar Kolektor — daftar transaksi per kolektor (ADHOC-90).
        'collector_payment_report' => [
            ActionCode::VIEW->value,
            ActionCode::EXPORT->value,
        ],

        // Dashboard Laporan CS (template Report-CS 2026.xlsx). UPDATE = CS
        // mengisi Kategori Cancel registrasi dari halaman laporan.
        'cs_report' => [
            ActionCode::VIEW->value,
            ActionCode::UPDATE->value,
            ActionCode::EXPORT->value,
        ],

        // Rekonsiliasi "SN terjual belum ditagih" (rancangan 2026-10-31 §5).
        'modem_sale_reconciliation' => [
            ActionCode::VIEW->value,
            ActionCode::EXPORT->value,
        ],

        'audit_logs' => [
            ActionCode::VIEW->value,
            ActionCode::EXPORT->value,
        ],

        'fop_tasks' => [
            ActionCode::VIEW->value,
            ActionCode::CREATE->value,
            ActionCode::UPDATE->value,
            ActionCode::DELETE->value,
            ActionCode::UPDATE_SENSITIVE->value,
            ActionCode::CANCEL->value,
            // Setujui / tolak rekomendasi teknisi dari NOC — satu keputusan,
            // satu permission (pola sama device_retrieval_review.review).
            ActionCode::REVIEW->value,
        ],

        'sla_timeline' => [
            ActionCode::VIEW->value,
            ActionCode::UPDATE->value,
        ],

        'tickets' => [
            ActionCode::VIEW->value,
            ActionCode::CREATE->value,
            // Close/Escalate/Return (Ticket::close()/escalateToNoc()/escalateToFop()/
            // returnToHelpdesk()) — satu permission generik buat aksi-aksi itu,
            // otorisasi per-handler (siapa lagi pegang tiket) dicek di
            // TicketService, bukan di sini.
            ActionCode::UPDATE->value,
            // Batalkan tiket pra-FOP (Ticket::cancel()) — permission terpisah
            // dari UPDATE biar bisa diatur independen lewat matrix role (mis.
            // NOC boleh close/escalate tapi gak boleh batalkan).
            ActionCode::CANCEL->value,
            // Proses tiket yang sedang dipegang pihak lain (pra-FOP saja),
            // lihat Ticket::canBeHandledBy().
            ActionCode::ACT_ANY->value,
            // Sertakan rekomendasi teknisi + tanggal saat Assign FOP
            // (docs/plan/fop/rancangan-rekomendasi-teknisi-noc.md).
            ActionCode::RECOMMEND->value,
        ],

        // Arsip Ticket Selesai & Dibatalkan — dulu numpang `tickets.view` lewat
        // route bucket generik `/tickets/{bucket}`, jadi gak bisa di-toggle
        // per-halaman di Role Matrix. Sekarang masing-masing halaman (route +
        // controller sendiri) punya permission sendiri, pola sama persis
        // customers.terminated/customers.failed di atas.
        'tickets.selesai' => [
            ActionCode::VIEW->value,
        ],

        'tickets.dibatalkan' => [
            ActionCode::VIEW->value,
        ],

        // History Ticketing — halaman arsip SEMUA tiket (semua handler & status,
        // termasuk yang masih jalan), pengganti sheet Excel Helpdesk lama.
        // Permission sendiri, BUKAN numpang tickets.view: isinya lintas-bucket
        // dan bisa diekspor, jadi harus bisa dimatikan per-role tanpa mencabut
        // akses tiket sehari-hari (docs/plan/analisa-halaman-history-ticketing.md §6).
        'tickets.history' => [
            ActionCode::VIEW->value,
            ActionCode::EXPORT->value,
        ],

        // Worksheet NOC & Dashboard NOC — feature terpisah dari 'tickets'
        // (bukan cuma aksi atas tiket, tapi AKSES HALAMAN KERJA) biar RBAC-nya
        // bisa diatur independen. Worksheet NOC sekarang SATU halaman tanpa
        // tab (ADHOC-06), jadi `noc_worksheet.view` yang jadi gerbangnya.
        'noc_worksheet' => [
            ActionCode::VIEW->value,
        ],

        'noc_dashboard' => [
            ActionCode::VIEW->value,
        ],

        // Leaderboard performa individu (siapa nutup/eskalasi berapa tiket,
        // rata-rata solving time, SLA breach per orang) — sub-feature
        // TERPISAH dari `noc_dashboard.view`, sengaja bukan numpang: data
        // performa personal dianggap lebih sensitif dari sekadar monitoring
        // antrean, jadi harus bisa dimatikan independen lewat Role Matrix.
        // docs/plan/noc-dashboard-analysis.md §2.
        'noc_dashboard.performance' => [
            ActionCode::VIEW->value,
        ],

        // DELETE digenerate tapi TIDAK dipasang ke route CRUD — kategori
        // di-toggle is_active, bukan dihapus keras (pola sama dengan packages),
        // biar kategori yang sudah dipakai tiket lama gak kehilangan jejak.
        'ticket_issue_categories' => [
            ActionCode::VIEW->value,
            ActionCode::CREATE->value,
            ActionCode::UPDATE->value,
            ActionCode::DELETE->value,
        ],

        // Master Barang/Material, Kategori Barang, dan Alat Kerja.
        //
        // PermissionGeneratorService melakukan loop atas daftar INI, bukan atas
        // tabel `features` — feature yang punya seeder tapi tidak terdaftar di
        // sini permission-nya tidak pernah lahir, tanpa error apa pun. `items`
        // sempat begitu (ADHOC-11): halamannya cuma bisa diakses Owner lewat
        // wildcard `*` dan tidak bisa diberikan ke role lain lewat Role Matrix.
        // Tiap FeatureSeeder baru WAJIB menambah entri di sini juga.
        //
        // DELETE digenerate tapi TIDAK dipasang ke route CRUD — ketiganya
        // di-toggle is_active, bukan dihapus keras, biar baris yang sudah
        // dipakai laporan lama tidak kehilangan rujukan.
        'items' => [
            ActionCode::VIEW->value,
            ActionCode::CREATE->value,
            ActionCode::UPDATE->value,
            ActionCode::DELETE->value,
        ],

        'item_categories' => [
            ActionCode::VIEW->value,
            ActionCode::CREATE->value,
            ActionCode::UPDATE->value,
            ActionCode::DELETE->value,
        ],

        'work_tools' => [
            ActionCode::VIEW->value,
            ActionCode::CREATE->value,
            ActionCode::UPDATE->value,
            ActionCode::DELETE->value,
        ],

        // Master Rekening Bank (ADHOC-95). SENGAJA tanpa DELETE: payment
        // menunjuk rekening lewat FK, yang tak dipakai lagi dinonaktifkan
        // (toggle = `.update`). Assignment role diatur di Role Matrix.
        'master_rekening' => [
            ActionCode::VIEW->value,
            ActionCode::CREATE->value,
            ActionCode::UPDATE->value,
        ],

        // Saldo Pelanggan (ADHOC-92) — cuma VIEW, penyesuaian saldo manual
        // di luar scope rancangan §4.3.
        'customer_balance' => [
            ActionCode::VIEW->value,
        ],

        // Kabel Melintang Jalan (ADHOC-205) — cuma VIEW (daftar pemantauan).
        // Penulisan rute ikut izin Pemasangan (customers.detail.installation.update)
        // dan penyelesaiannya ikut izin task DEAC, supaya tidak ada jalur kedua.
        'customer_cable_crossings' => [
            ActionCode::VIEW->value,
        ],

        // Pengaturan Over Kabel (ADHOC-334) — jatah kabel gratis + tarif per
        // meter. Tanpa CREATE/DELETE: tiap simpan = baris riwayat baru
        // (`.update`), baris lama tidak pernah dihapus.
        'cable_overage_settings' => [
            ActionCode::VIEW->value,
            ActionCode::UPDATE->value,
        ],

        // Pengaturan Kwitansi (ADHOC-335) — kop/teks/tata letak/ukuran kertas
        // kwitansi, global. Tanpa CREATE/DELETE: simpan & reset = baris
        // riwayat baru (`.update`), baris lama tidak pernah dihapus.
        'receipt_settings' => [
            ActionCode::VIEW->value,
            ActionCode::UPDATE->value,
        ],

        // Master Alasan Putus Langganan (ADHOC-69) — TERPISAH dari
        // `customers.deactivate` (dokumen §4.2): role yang cuma bisa
        // memproses form putus langganan (butuh `.view` buat isi dropdown)
        // belum tentu boleh CRUD master-nya sendiri. Punya DELETE (beda dari
        // `ticket_issue_categories`/`items` yang toggle-only) karena dijaga
        // `restrictOnDelete()` — alasan yang masih dipakai tidak bisa hapus.
        'termination_reasons' => [
            ActionCode::VIEW->value,
            ActionCode::CREATE->value,
            ActionCode::UPDATE->value,
            ActionCode::DELETE->value,
        ],

        // Master kategori Laporan CS (2026-11-30) — dulu enum, sekarang master
        // karena isinya terus bertambah mengikuti lapangan. CRUD penuh; DELETE
        // dijaga `restrictOnDelete()` (kategori terpakai cukup dinonaktifkan).
        'cancel_categories' => [
            ActionCode::VIEW->value,
            ActionCode::CREATE->value,
            ActionCode::UPDATE->value,
            ActionCode::DELETE->value,
        ],
        'package_change_categories' => [
            ActionCode::VIEW->value,
            ActionCode::CREATE->value,
            ActionCode::UPDATE->value,
            ActionCode::DELETE->value,
        ],

        // Pembebasan Tagihan Periode (ADHOC-87) — Request Putus Langganan +
        // Cuti Berlangganan. TERPISAH dari `customers.deactivate` dan
        // `customers.update` (G5 rancangan): membatalkan tagihan lebih berat
        // dari sekadar mengubah data pelanggan. CREATE = ajukan pembebasan
        // (waive), DELETE = cabut. Tidak ada halaman list tersendiri — muncul
        // inline di tab Tagihan Detail Pelanggan — jadi tidak perlu VIEW.
        'billing_waivers' => [
            ActionCode::CREATE->value,
            ActionCode::DELETE->value,
        ],

        // Modul Customer Acquisition (dipakai tim Busdev) — "Pelanggan
        // Aktif < 30 Hari Diverifikasi". CUMA VIEW di root: baris kebentuk
        // otomatis oleh CustomerObserver saat pelanggan diverifikasi admin,
        // dan "Harga Dikurangi PPN" dihitung live dari Biaya Langganan
        // (lihat CustomerAcquisition::getHargaDikurangiPpnAttribute()).
        'customer_acquisitions' => [
            ActionCode::VIEW->value,
        ],

        // Sub-feature TERPISAH — bukan numpang wildcard `.update` generik:
        // ini permission yang bakal DIPILIH admin di field
        // `package_categories.installation_fee_approval_permission` (Master
        // Kategori Paket), jadi kodenya harus jelas & spesifik ("siapa yang
        // boleh isi Biaya Instalasi"), bukan permission update serbaguna.
        'customer_acquisitions.installation_fee' => [
            ActionCode::UPDATE->value,
        ],

        // Antrean "Menunggu Verifikasi BD" (pelanggan kategori Bisnis
        // sebelum resmi ACTIVE) — CUMA VIEW, gerbang akses ke halaman.
        // Aksi tulis ("Verifikasi & Aktifkan") gerbangnya dinamis per
        // pelanggan (role dari Master Kategori Paket), bukan permission
        // statis kedua — lihat BusinessDevelopmentVerificationController.
        'business_development_verification' => [
            ActionCode::VIEW->value,
        ],

        // Antrean "Verifikasi Registrasi" — pelanggan hasil Registrasi
        // (non-Skip-Survey) menunggu disetujui Admin/CS sebelum Task+FopTask
        // Survey kebentuk (ADHOC-73). Beda dari business_development_verification
        // di atas: approve/reject di sini DUA aksi independen yang wajar
        // dipisah PIC-nya, jadi permission-nya statis 3 biji, bukan
        // gerbang-view + logic dinamis. Lihat
        // docs/plan/pendaftaran-pelanggan/analisa-verifikasi-registrasi.md §3.4.
        'customer_registration_verification' => [
            ActionCode::VIEW->value,
            ActionCode::APPROVE->value,
            ActionCode::REJECT->value,
        ],

        // Modul Gudang/Inventory (ADHOC-54) — docs/plan/warehouse/rancangan-ui.md §1.2.
        // `warehouse` root cuma VIEW (dashboard + ledger — §2.1/§2.9). Empat
        // sub-feature action-nya SENGAJA sempit (bukan CRUD generik) —
        // masing-masing satu aksi bisnis nyata, bukan create/update/delete
        // resource biasa.
        'warehouse' => [
            ActionCode::VIEW->value,
        ],

        'warehouse_branch_sale' => [
            ActionCode::VIEW->value,
            ActionCode::CREATE->value,
            ActionCode::RECEIVE->value,
        ],

        'warehouse_branch_sale_price' => [
            ActionCode::VIEW->value,
        ],

        'warehouse_transfer' => [
            ActionCode::VIEW->value,
            ActionCode::CREATE->value, // Pusat kirim (§2.2)
            ActionCode::RECEIVE->value, // Cabang konfirmasi terima (§2.3)
        ],

        // Cetak Invoice Transfer (rancangan-invoice-surat-jalan-transfer.md,
        // §7 keputusan #5) — root TERPISAH dari `warehouse_transfer`, BUKAN
        // action baru di root itu. Invoice py harga satuan tiap barang;
        // `warehouse_transfer.view` juga dipegang pop_admin cabang (buat
        // liat Surat Jalan-nya sendiri) — kalau invoice numpang action di
        // root yang sama, cabang otomatis ikut liat harga barang Pusat.
        // Surat Jalan SENGAJA TIDAK dapat root sendiri — dia reuse
        // `warehouse_transfer.view` apa adanya (gak ada data sensitif buat
        // disembunyikan dari sisi manapun).
        'warehouse_transfer_invoice' => [
            ActionCode::VIEW->value,
        ],

        'warehouse_issue' => [
            ActionCode::VIEW->value,
            ActionCode::CREATE->value, // Cabang → Teknisi (§2.4)
        ],

        // SENGAJA cuma satu action (VIEW) — "lihat custody sendiri" TIDAK
        // butuh permission terpisah sama sekali (embedded di halaman Task
        // teknisi existing, discope `custodian=auth()->id()` di query, bukan
        // digerbangi permission). §1.2/§3 rancangan-ui.md — jangan tambah
        // action `view_own` ke sini, itu koreksi eksplisit yang sudah
        // diputuskan (beda dari `task.view.own` yang exception, bukan pola
        // reusable — lihat app/Enums/ActionCode.php).
        'warehouse_custody' => [
            ActionCode::VIEW->value,
        ],

        'warehouse_traceability' => [
            ActionCode::VIEW->value,
        ],

        // Ketahuan kelewat pas nutup Fase 8 UI — InventoryAdjustmentService/
        // InventoryReassignService udah jadi sejak Fase 6, tapi belum py
        // permission (baru kepikiran begitu nulis controller/view-nya).
        // Cuma CREATE — kontrol-anti-manipulasi.md §1 (revisi): TANPA gerbang
        // approval berjenjang, monitoring berbasis status barang di ledger.
        'warehouse_adjustment' => [
            ActionCode::CREATE->value,
        ],

        'warehouse_reassign' => [
            ActionCode::CREATE->value,
        ],

        // Fase 2 P2 (2026-09-03, fase-2-adaptasi-wms.md) — laporan agregat
        // periodik (movement + kerugian per gudang/cabang). Cuma VIEW,
        // read-only murni — data mentahnya udah tercatat di ledger, ini
        // cuma nyusun ulang jadi angka per periode.
        'warehouse_report' => [
            ActionCode::VIEW->value,
        ],

        // Laporan Barang Terjual ke Pelanggan (Ownership Modem Sewa/Beli,
        // Task 9) — halaman sendiri di bawah `warehouse_report`, pola sama
        // `tickets.selesai`. Cuma VIEW, read-only — data mentah di
        // `inventory_serial_sales` (Task 1).
        'warehouse_report.sold_to_customer' => [
            ActionCode::VIEW->value,
        ],

        // Rekap Pemakaian Material Lapangan (/warehouse/usage) — sub-feature
        // di bawah `warehouse` (BUKAN root baru), supaya bisa di-grant ke
        // `fop` tanpa ikut membuka Stok/Scan/History/Damaged/Retrievals lewat
        // `warehouse.view` penuh — rutenya digerbangi OR (`warehouse.view|warehouse.usage.view`).
        'warehouse.usage' => [
            ActionCode::VIEW->value,
        ],

        // Barang Terpasang di Infrastruktur (state saat ini, bukan log
        // periode) — permission SEMPIT terpisah dari `warehouse.view`,
        // SENGAJA TIDAK di-OR di route supaya role lama yang cuma punya
        // `warehouse.view` (pic_gudang/pop_admin/atasan) gak otomatis
        // tembus. Keputusan user 2026-11-05: admin_gudang dulu.
        'warehouse.infra_stock' => [
            ActionCode::VIEW->value,
        ],

        // Permintaan Stok Cabang→Pusat (2026-09-03) — jawaban gap "cabang
        // habis stok, Pusat gak sadar". APPROVE/REJECT dipegang sisi Pusat
        // (fulfill/tolak), CANCEL dipegang pengaju sendiri (dicek scope
        // "punya sendiri" di Controller, bukan permission terpisah — pola
        // sama kolektor.pay).
        'warehouse_stock_request' => [
            ActionCode::VIEW->value,
            ActionCode::CREATE->value,
            ActionCode::APPROVE->value,
            ActionCode::REJECT->value,
            ActionCode::CANCEL->value,
        ],

        // Surat Pengajuan Barang (gap #2 dari 3 feature report 2026-11-05) —
        // TANPA .cancel: reject FINAL (keputusan user), gak ada revisi di
        // dokumen yang sama.
        'warehouse_pengajuan_barang' => [
            ActionCode::VIEW->value,
            ActionCode::CREATE->value,
            ActionCode::APPROVE->value,
            ActionCode::REJECT->value,
        ],

        // Kelola PIC Gudang per Cabang (ADHOC-313, 2026-11-23). Dulu halaman
        // ini numpang `users.update` — siapa pun yang boleh edit user otomatis
        // bisa menunjuk/mencabut PIC, dan Role Matrix gak punya baris untuk
        // mengaturnya. Tiga aksi = tiga tombol nyata di halaman: buka, tunjuk,
        // cabut. TANPA .update — penunjukan cuma pasangan (cabang, user);
        // "ubah" = cabut lalu tunjuk ulang.
        'warehouse_pic_gudang' => [
            ActionCode::VIEW->value,
            ActionCode::CREATE->value,
            ActionCode::DELETE->value,
        ],

        // Master node jaringan ber-port (ODC/ODP/dst), dulu `network_odps`.
        // Di-rename di baris Feature yang SAMA oleh migration reshape
        // (2026_10_12_110300), jadi role_permissions lama tetap nempel.
        // Node kosong dapat dihapus; node dengan dependensi hanya dinonaktifkan.
        'network_nodes' => [
            ActionCode::VIEW->value,
            ActionCode::CREATE->value,
            ActionCode::UPDATE->value,
            ActionCode::DELETE->value,
            ActionCode::REGISTER_INFRA->value,
        ],

        // Master Kabel / ruas kabel antar node (ADHOC-326). Feature sendiri,
        // bukan numpang `network_nodes`: teknisi boleh MELIHAT kabel (tahu
        // kabel mana yang dikerjakan) tanpa akses Master Node. Tanpa delete —
        // kabel yang tidak dipakai dibongkar (status), riwayat meter tetap.
        'network_cables' => [
            ActionCode::VIEW->value,
            ActionCode::CREATE->value,
            ActionCode::UPDATE->value,
        ],

        // Dashboard Analitik FOP (docs/plan/analisa-dashboard-analitik-fop.md)
        // — pola & performa lintas periode (alat kerja, wilayah, beban/solving
        // teknisi, backlog, durasi terlama). Feature SENDIRI, bukan numpang
        // `task.view.all` (dashboard operasional harian `/fop`) — audiens
        // beda (dibuka mingguan/bulanan buat evaluasi, bukan tiap shift) dan
        // harus bisa dimatikan per-role independen. Cuma VIEW, read-only murni.

        'fop_analytics' => [
            ActionCode::VIEW->value,
        ],

        // Master Agent (Skema 3, 2026-09-12) — mitra akuisisi pelanggan,
        // BUKAN akun login. Dikelola Business Development, dipakai sebagai
        // dropdown saat mendaftarkan pelanggan atas nama Agent.
        'agents' => [
            ActionCode::VIEW->value,
            ActionCode::CREATE->value,
            ActionCode::UPDATE->value,
        ],

        // Restriksi Paket per Role (Skema 1, 2026-09-12) — halaman kelola
        // daftar paket global yang boleh dipilih role ber-
        // `is_package_restricted` (mis. Sales, Teknisi). Toggle role mana
        // yang kena restriksi tetap lewat Role Management (roles.update)
        // yang sudah ada, BUKAN lewat sini.
        'package_restrictions' => [
            ActionCode::VIEW->value,
            ActionCode::UPDATE->value,
        ],

        // Dashboard Omset Sales (Skema 2, 2026-09-12) — Business Development
        // memantau omset (Biaya Langganan - PPN 11%) per Sales, per periode.
        // Cuma VIEW: murni agregasi dari CustomerAcquisition, gak ada input
        // manual sama sekali.
        'sales_omset_dashboard' => [
            ActionCode::VIEW->value,
        ],

        // List Pelanggan Bisnis — daftar pelanggan kategori paket Bisnis
        // (harga, alat ditinggalkan, biaya instalasi, tgl aktivasi). Cuma
        // VIEW: murni turunan data pelanggan/paket/gudang, tanpa input manual.
        'business_customers' => [
            ActionCode::VIEW->value,
        ],

        // Laporan Bisnis — Laporan Tagihan, Pembayaran & Bulanan Admin khusus
        // tagihan segmen Bisnis (docs/plan/rancangan-laporan-segmen-bisnis.md).
        // Feature sendiri, bukan numpang `reports`/`collector_report`: role
        // yang boleh melihat laporan Home belum tentu boleh melihat Bisnis.
        'business_report' => [
            ActionCode::VIEW->value,
            ActionCode::EXPORT->value,
        ],

        // Antrean "Verifikasi Biaya C-REQ" — task C-REQ yang ditandai
        // berbayar oleh teknisi (`TaskCreqDetail::is_billable`) menunggu
        // disetujui/ditolak CS sebelum boleh diteruskan ke Tagihan Manual.
        // Pola SAMA PERSIS `customer_registration_verification`: approve &
        // reject permission STATIS terpisah dari view, bukan gerbang view +
        // logic dinamis, karena dua aksi ini wajar dipisah PIC-nya.
        // docs/plan/task-teknisi/rancangan-biaya-creq-verifikasi-cs.md §6.
        'creq_billing_verification' => [
            ActionCode::VIEW->value,
            ActionCode::APPROVE->value,
            ActionCode::REJECT->value,
        ],

        // Review Penarikan Alat — laporan DEAC gagal yang menunggu keputusan
        // FOP. `review` (approve/tolak) cuma untuk FOP; CS & BD cuma `view` +
        // `comment` (keputusan user K4).
        // docs/plan/warehouse/analisa-review-penarikan-deac.md §3.3.
        'device_retrieval_review' => [
            ActionCode::VIEW->value,
            ActionCode::REVIEW->value,
            ActionCode::COMMENT->value,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | View Permission Overrides (Dependency Chaining)
    |--------------------------------------------------------------------------
    |
    | RoleManagementService::syncPermissions() dependency chaining (S6) butuh
    | tahu kode permission "view" milik tiap Feature buat auto-grant induk
    | saat anak dicentang. Default konvensinya "{feature_code}.view".
    |
    | Sebagian Feature (mis. tasks.fop / tasks.teknisi dari TaskFeatureSeeder)
    | gak ikut konvensi ini karena kode permission view-nya beda nama
    | (task.view.all / task.view.own). Daftarkan pengecualiannya di sini
    | biar RoleManagementService gak perlu hardcode per-fitur di kode PHP.
    |
    | Format: 'feature_code' => 'kode_permission_view'
    |
    */
    'view_permission_overrides' => [
        'tasks.fop' => 'task.view.all',
        'tasks.teknisi' => 'task.view.own',
    ],

    /*
    |--------------------------------------------------------------------------
    | Fitur yang DIKECUALIKAN dari auto-grant `view`
    |--------------------------------------------------------------------------
    |
    | RoleManagementService::syncPermissions() otomatis ikut mencentang
    | `{feature}.view` setiap kali ada permission anak yang dicentang —
    | masuk akal untuk hampir semua fitur: percuma memberi hak "ubah" tanpa
    | hak "lihat" halamannya.
    |
    | Tidak berlaku di sini. Pada `cash_deposit`, `view` BUKAN "halaman yang
    | sama tapi baca saja": ia pandangan PEMERIKSA — posisi kas admin mana pun
    | dalam scope, antrean pemeriksaan, dan rincian sumber sampai nama
    | pelanggan. Admin cukup `create` (menyetor + riwayat sendiri di Worksheet
    | Admin). Tanpa pengecualian ini, mencentang "Setor" diam-diam memberi
    | admin pandangan yang justru sengaja dipisahkan darinya.
    |
    | docs/plan/kolektor/analisa-setoran-kas-admin.md §10.
    |
    | `customers` (bug 2026-09-29): `customers.view` = halaman List Data
    | Pelanggan (lintas status, dalam scope) — BUKAN syarat aksi lain. Tambah
    | (`customers.create`), Edit, Putus Langganan, Hapus punya route +
    | permission sendiri, dan setelah simpan diarahkan lewat
    | CustomerController::redirectToCustomer() yang sudah menangani user tanpa
    | akses List/Detail. Dulu role Teknisi yang cuma dicentang "Tambah/Buat"
    | diam-diam ikut dapat List Data Pelanggan begitu matrix disimpan.
    | Sub-fitur (Import, Detail) tetap dirantai di UI matrix seperti biasa;
    | pengecualian ini cuma menghentikan server menambah `customers.view`
    | tanpa dicentang admin.
    */
    'view_autogrant_exempt' => [
        'cash_deposit',
        'customers',
        // Bug 2026-10: mencentang kolektor.pay / kolektor.deposit / kolektor.visit
        // dulu diam-diam mencentang kolektor.view (Worklist). Akibatnya, admin
        // yang sengaja mencabut "Buka Worklist" untuk teknisi melihatnya kembali
        // tercentang setelah disimpan. Worklist = halaman berbasis assignment,
        // bukan hak yang otomatis ikut hak bayar.
        'kolektor',
    ],

    /*
    |--------------------------------------------------------------------------
    | Batas Rantai Auto-Grant `view` — Channel QR/Portal Independen
    |--------------------------------------------------------------------------
    |
    | Sub-fitur `*.qr` (`customers.qr`, `tickets.qr`, `kolektor.qr`) SECARA
    | SENGAJA cuma menumpang struktur tree Fitur biar rapi di menu Role
    | Matrix — bukan tab navigasi dashboard Operasional. Aksesnya datang
    | dari alur scan QR / Portal Pelanggan (lihat QrScanController,
    | StaffPortalTokenService), 100% terpisah dari halaman `tickets.view`
    | atau `kolektor.view` di Operasional.
    |
    | Tanpa daftar ini, RoleManagementService::syncPermissions() tetap NAIK
    | ke fitur induk (`tickets`, `kolektor`, `customers`) dan diam-diam ikut
    | mencentang `.view` DASHBOARD OPERASIONAL induknya begitu permission
    | `.qr` dicentang — mencampur dua channel akses yang harus independen.
    | Contoh nyata: role Kolektor SEHARUSNYA bisa dapat `tickets.qr.create`
    | (buat bikin tiket lewat QR) tanpa terpaksa ikut dapat `tickets.view`
    | (akses penuh dashboard Ticketing Operasional).
    |
    | Beda dengan `view_autogrant_exempt` di atas — itu cuma melewati fitur
    | ITU SENDIRI lalu tetap naik ke induknya. Daftar ini menghentikan
    | rantai TOTAL begitu ketemu kode fiturnya: tidak menambah `.view`
    | fitur ini MAUPUN fitur induk mana pun di atasnya.
    |
    | Daftar ini juga dibaca UI Role Matrix (roles/matrix.blade.php →
    | `data-independent-channel`): checkbox fitur di sini TIDAK dikunci
    | menunggu "Lihat Data" induknya dan tidak memaksa-centang induknya.
    | Satu daftar untuk server & UI — dulu UI menebak sendiri lewat akhiran
    | `.qr`, jadi fitur independen non-QR tetap terkunci di layar.
    |
    | `customers.terminated` / `customers.failed` / `customers.registration`
    | (bug 2026-09-29): cuma menumpang tree `customers` supaya rapi di
    | matrix. List Putus & List Gagal punya route + controller + permission
    | sendiri (routes/web.php), Skip Survey cuma kemampuan di form Registrasi
    | (digerbangi `customers.create` + `customers.registration.skip_survey`).
    | Tanpa batas ini, role yang cuma boleh buka List Putus terpaksa ikut
    | dapat `customers.view` = List Data Pelanggan aktif lintas status.
    */
    'view_autogrant_chain_boundary' => [
        'customers.qr',
        'tickets.qr',
        'kolektor.qr',
        'customers.terminated',
        'customers.failed',
        'customers.registration',
        // Arsip Ticketing (bug 2026-12-01): cuma numpang tree `tickets` supaya rapi di matrix.
        // Punya route + permission sendiri (tickets.*.view). Tanpa ini, role yang cuma boleh
        // History/Selesai/Dibatalkan dipaksa ikut mencentang `tickets.view` (Pusat Gangguan).
        'tickets.selesai',
        'tickets.dibatalkan',
        'tickets.history',
    ],

    /*
    |--------------------------------------------------------------------------
    | Permission Name Overrides (Label Kontekstual)
    |--------------------------------------------------------------------------
    |
    | Sebagian permission yang digenerate PermissionGeneratorService dari
    | allowed_actions di atas butuh label tampilan yang beda dari nama Action
    | generik (mis. Action `update_sensitive` namanya "Update Timer SLA" —
    | itu gak relevan buat fitur di luar SLA timeline). Daftarkan override
    | label per kode permission di sini; PermissionGeneratorService bakal
    | pasang label ini setiap kali permission itu dibuat ATAU ditemukan masih
    | null — jadi gak bergantung ke migration one-off yang timingnya gak
    | reliable (lihat docs/post-mvp/rbac/migrasi-mapping-permission.md bagian 9).
    |
    | Format: 'kode_permission' => 'Label tampilan'
    |
    */
    'permission_name_overrides' => [
        'fop_tasks.update_sensitive' => 'Ubah Kategori & Prioritas Tiket',
        'customers.detail.devices.update_sensitive' => 'Ubah Data Sensitif Perangkat',
        'customers.detail.devices.view_sensitive' => 'Lihat Data Sensitif Perangkat',
        'customers.detail.devices.retrieve' => 'Ambil Alat Pelanggan Putus Langganan',
        'customers.detail.view' => 'Lihat Detail Pelanggan',
        'customers.terminated.view' => 'Lihat List Pelanggan Putus',
        'customers.failed.view' => 'Lihat List Pelanggan Gagal',
        'customers.registration.skip_survey' => 'Skip Survey saat Registrasi (Input Data Survey Langsung)',
        'customers.registration.bypass' => 'Bypass Pelanggan (Langsung Aktif, Data Migrasi Terlewat)',

        // QR pelanggan (docs/plan/qr-code/rancangan-qr-pelanggan-final.md)
        'customers.qr.view' => 'Lihat Status Token QR Pelanggan',
        'customers.qr.create' => 'Terbitkan Token QR Pelanggan',
        'customers.qr.cancel' => 'Cabut Token QR Pelanggan',
        'customers.qr.print' => 'Cetak Stiker QR Pelanggan',
        'tasks.qr_attendance.create' => 'Absen Task via Scan QR (Fase 3)',
        // Scan QR internal (2026-08-27) — kamera DI DALAM app ini, bukan
        // app scanner luar (lihat resources/js/qr-scan.js kenapa).
        'qr_scan.view' => 'Buka Halaman Scan QR Internal (Staf)',

        // Modul Ticketing — tiap halaman punya permission sendiri, jadi
        // labelnya harus nyebut NAMA HALAMAN-nya biar di Role Matrix kelihatan
        // jelas mana yang lagi di-toggle (bukan cuma "Lihat"/"Buat" generik).
        'tickets.create' => 'Buka Halaman New Ticket (Worksheet)',
        'tickets.view' => 'Lihat Ticket & Detailnya',
        'tickets.update' => 'Aksi Ticket (Selesai/Assign NOC/Assign FOP/Oncheck/Kembalikan)',
        'tickets.cancel' => 'Batalkan Ticket (pra-FOP)',
        'tickets.act_any' => 'Proses Ticket Milik Pihak Lain (pra-FOP)',
        'tickets.recommend' => 'Rekomendasikan Teknisi saat Assign FOP',
        'fop_tasks.review' => 'Setujui / Tolak Rekomendasi Teknisi NOC',
        'tickets.selesai.view' => 'Lihat Halaman Ticket Selesai',
        'tickets.dibatalkan.view' => 'Lihat Halaman Ticket Dibatalkan',
        'tickets.history.view' => 'Lihat Halaman History Ticketing (semua tiket)',
        'tickets.history.export' => 'Ekspor History Ticketing ke Excel',
        'noc_worksheet.view' => 'Akses Modul Worksheet NOC',
        'noc_dashboard.view' => 'Lihat Halaman Dashboard NOC',
        'noc_dashboard.performance.view' => 'Lihat Leaderboard Performa Individu (Helpdesk/NOC)',

        // Modul Kolektor — dua halaman, dua audiens (analisa-alur-kolektor-2.0
        // §9). Labelnya nyebut halamannya biar di Role Matrix kelihatan mana
        // yang lagi di-toggle: halaman admin atau halaman kolektor.
        'kolektor.view' => 'Lihat Worklist Kolektor (pelanggan sendiri)',
        'kolektor.pay' => 'Catat Pembayaran dari Worklist Sendiri',
        'kolektor.deposit' => 'Setor Hasil Tagihan ke Admin',
        'kolektor.visit' => 'Catat Kunjungan Tanpa Hasil (tidak ada orang/menolak/janji)',
        'collector_worksheet.view' => 'Akses Halaman Worksheet Admin (Kolektor)',
        'collector_worksheet.assign' => 'Assign / Lepas Pelanggan ke Kolektor',
        'collector_worksheet.validate' => 'Cross Check & Verifikasi Setoran Kolektor',
        'collector_worksheet.approve' => 'Hapus Buku Selisih Setoran (kerugian diakui)',
        'collector_worksheet.print' => 'Cetak Kwitansi Pembayaran (ber-QR)',
        'collector_worksheet.upload' => 'Upload & Cocokkan Kwitansi',
        'collector_worksheet.deposit' => 'Setor Atas Nama Kolektor (kolektor tidak bisa akses)',
        'agent_worksheet.view' => 'Akses Halaman Worksheet Agent (Kolektor)',
        'agent_worksheet.assign' => 'Assign / Lepas Pelanggan ke Agent',
        'agent_worksheet.validate' => 'Verifikasi Setoran Agent',
        'agent_worksheet.approve' => 'Hapus Buku Selisih Setoran Agent',
        'cash_deposit.view' => 'Akses Halaman Setoran Kas (Admin)',
        'cash_deposit.create' => 'Menyetorkan Kas ke Owner / Bank',
        'cash_deposit.validate' => 'Periksa & Tutup Setoran Kas Admin',
        'cash_deposit.approve' => 'Tutup Selisih Setoran Kas (kerugian/kelebihan diakui)',

        'invoices.approve' => 'Hapus Buku Piutang (Tak Tertagih)',
        'collector_report.view' => 'Lihat Laporan Bulanan Admin',
        'collector_report.export' => 'Ekspor Laporan Bulanan Admin ke Excel',
        'collector_payment_report.view' => 'Lihat Laporan Bayar Kolektor (tabel bayar per kolektor)',
        'collector_payment_report.export' => 'Ekspor Laporan Bayar Kolektor ke Excel',
        'cs_report.view' => 'Lihat Dashboard Laporan CS',
        'cs_report.update' => 'Isi Kategori Cancel Registrasi (Laporan CS)',
        'cs_report.export' => 'Export Laporan CS ke Excel (Bulanan + Semester 1 & 2)',
        'modem_sale_reconciliation.view' => 'Lihat Rekonsiliasi SN Terjual Belum Ditagih',
        'modem_sale_reconciliation.export' => 'Ekspor Rekonsiliasi SN Terjual Belum Ditagih ke CSV',

        // Skema 1-3 Business Development (2026-09-12)
        'agents.view' => 'Lihat Master Agent',
        'agents.create' => 'Tambah Agent',
        'agents.update' => 'Ubah Agent',
        'package_restrictions.view' => 'Lihat Restriksi Paket per Role',
        'package_restrictions.update' => 'Atur Daftar Paket Restriksi',
        'sales_omset_dashboard.view' => 'Lihat Dashboard Omset Sales',
        'business_customers.view' => 'Lihat List Pelanggan Bisnis',
        'business_report.view' => 'Lihat Laporan Bisnis (Tagihan, Pembayaran & Bulanan Admin pelanggan paket Bisnis)',
        'business_report.export' => 'Ekspor Laporan Bisnis ke CSV/Excel',
        'customer_balance.view' => 'Lihat Saldo Pelanggan',
        'customer_cable_crossings.view' => 'Lihat Daftar Kabel Melintang Jalan',

        // Verifikasi Biaya C-REQ (docs/plan/task-teknisi/rancangan-biaya-creq-verifikasi-cs.md)
        'creq_billing_verification.view' => 'Lihat Antrean Verifikasi Biaya C-REQ',
        'creq_billing_verification.approve' => 'Setujui Biaya C-REQ (lanjut ke Tagihan Manual)',
        'creq_billing_verification.reject' => 'Tolak Biaya C-REQ',

        // Review Penarikan Alat (docs/plan/warehouse/analisa-review-penarikan-deac.md)
        'device_retrieval_review.view' => 'Lihat Review Penarikan Alat (DEAC gagal)',
        'device_retrieval_review.review' => 'Approve / Tolak Laporan Penarikan Alat Gagal',
        'device_retrieval_review.comment' => 'Komentar pada Laporan Penarikan Alat',

        'warehouse_branch_sale.view' => 'Lihat Dokumen Jual Beli SN Antar Cabang',
        'warehouse_branch_sale.create' => 'Jual dan Kirim SN ke Cabang Lain',
        'warehouse_branch_sale.receive' => 'Konfirmasi SN Dibeli dari Cabang Lain',
        'warehouse_branch_sale_price.view' => 'Lihat Harga dan Kewajiban Jual Beli Antar Cabang',

        // Laporan Barang Terjual ke Pelanggan (Ownership Modem Sewa/Beli, Task 9)
        'warehouse_report.sold_to_customer.view' => 'Lihat Laporan Barang Terjual ke Pelanggan',

        // Rekap Pemakaian Material Lapangan (/warehouse/usage)
        'warehouse.usage.view' => 'Lihat Rekap Pemakaian Material Lapangan',
        'warehouse.infra_stock.view' => 'Lihat Barang Terpasang di Infrastruktur',

        // Kelola PIC Gudang per Cabang (ADHOC-313)
        'warehouse_pic_gudang.view' => 'Lihat Daftar PIC Gudang per Cabang',
        'warehouse_pic_gudang.create' => 'Tunjuk PIC Gudang Cabang',
        'warehouse_pic_gudang.delete' => 'Cabut Penunjukan PIC Gudang Cabang',
    ],
];
