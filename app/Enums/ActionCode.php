<?php

namespace App\Enums;

enum ActionCode: string
{
    case VIEW = 'view';
    case PUBLISH = 'publish';
    case CREATE = 'create';
    case UPDATE = 'update';
    case DELETE = 'delete';
    case IMPORT = 'import';
    case EXPORT = 'export';
    case PRINT = 'print';
    case APPROVE = 'approve';
    case REJECT = 'reject';
    case ACTIVATE = 'activate';
    case DEACTIVATE = 'deactivate';
    case ASSIGN = 'assign';
    case VALIDATE = 'validate';
    case CANCEL = 'cancel';
    case UPLOAD = 'upload';
    case DOWNLOAD = 'download';
    case VIEW_SENSITIVE = 'view_sensitive';
    case UPDATE_SENSITIVE = 'update_sensitive';
    case RETRIEVE = 'retrieve';

    /**
     * Kolektor mencatat pembayaran dari Worklist-nya sendiri. SENGAJA bukan
     * CREATE: `kolektor.create` ambigu (bikin kolektor, atau bikin
     * pembayaran?), dan kewenangannya jauh lebih sempit ketimbang
     * `payments.create` — cuma invoice pelanggan yang ter-assign ke dirinya.
     *
     * docs/plan/kolektor/analisa-alur-kolektor-2.0.md §14.1.
     */
    case PAY = 'pay';

    /**
     * Kolektor menyerahkan hasil tagihannya ke admin. Terpisah dari PAY:
     * boleh menagih tak otomatis boleh menyetor, dan sebaliknya — mis. saat
     * seorang kolektor sementara dilarang memegang kas.
     */
    case DEPOSIT = 'deposit';

    /**
     * Kolektor mencatat hasil kunjungan yang TIDAK menghasilkan uang
     * (tidak ada orang / menolak / janji bayar). Terpisah dari PAY karena
     * inilah kewajiban pelaporan yang justru harus tetap jalan waktu kolektor
     * pulang dengan tangan kosong.
     */
    case VISIT = 'visit';

    /**
     * Sales melewati tahap survey lapangan saat Registrasi Pelanggan —
     * data survey (ODP terdekat, estimasi kabel, tingkat kesulitan, foto
     * rumah/ODP, titik koordinat) diinput langsung di form registrasi.
     * Pelanggan lompat ke antrean ACC Admin, gak pernah masuk antrean Survey
     * teknisi. Permission sempit & terpisah dari `customers.create` biasa
     * karena membuka tahap workflow, bukan cuma isi field pelanggan.
     */
    case SKIP_SURVEY = 'skip_survey';

    /**
     * Bypass Pelanggan (2026-11-15) — pelanggan legacy yang terlewat migrasi
     * (sudah terpasang & administrasinya beres di luar sistem) didaftarkan
     * lewat form registrasi dan LANGSUNG `active`: tanpa verifikasi
     * registrasi, survey, pemasangan, maupun Tagihan Awal. Lebih lebar dari
     * SKIP_SURVEY (yang masih lewat pemasangan + verifikasi), jadi dipisah
     * supaya Role Matrix bisa memberi salah satunya saja.
     */
    case BYPASS = 'bypass';

    /**
     * Konfirmasi FISIK "barang sudah nyampe" (Transfer Pusat→Cabang). SENGAJA
     * bukan APPROVE: itu keputusan setuju/tolak berbasis kebijakan, ini
     * pengakuan kejadian fisik oleh penerima sendiri (acknowledgment digital
     * — docs/plan/warehouse/kontrol-anti-manipulasi.md §4), gak ada opsi
     * "tolak seluruhnya", cuma partial-match kalau SN gak cocok.
     */
    case RECEIVE = 'receive';

    /**
     * Ganti paket internet pelanggan aktif (Paket A → Paket B). SENGAJA
     * bukan UPDATE: `customers.detail.packages.update` sudah dipakai form
     * edit pelanggan umum (bisa ubah field paket bareng identitas/alamat
     * dalam satu submit). Ganti paket itu aksi billing tersendiri — efeknya
     * baru kepakai tagihan periode berikutnya — jadi digerbangi permission
     * terpisah, bukan numpang wildcard `.update` yang lebih longgar.
     */
    case CHANGE = 'change';

    /**
     * Registrasi SN aset infrastruktur yang sudah lama berdiri di lapangan
     * tapi belum pernah masuk ledger (`InventoryTransactionType::REGISTER_INFRA`).
     * SENGAJA bukan `CREATE` biasa — jalur ledger khusus ini bisa menciptakan
     * aset langsung `DEPLOYED` TANPA jejak penerimaan Gudang normal
     * (RECEIVE/ISSUE), jadi permission-nya digerbangi sempit & terpisah,
     * bukan numpang wildcard `network_nodes.create`.
     */
    case REGISTER_INFRA = 'register_infra';

    /**
     * Isolir/aktivasi-kembali layanan pelanggan (toggle status
     * active <-> suspended). SENGAJA bukan `UPDATE`: sebelumnya numpang
     * `customers.update`, jadi role yang cuma butuh edit field pelanggan
     * biasa otomatis bisa isolir juga. Aksi service-impacting, wajib
     * permission sendiri — pola sama kayak `customers.deactivate`.
     */
    case ISOLIR = 'isolir';

    /**
     * Memutuskan laporan penarikan alat yang gagal (DEAC): Approve
     * (pelanggan dibebaskan) atau Tolak (deact diulang lewat task baru).
     * SENGAJA bukan pasangan APPROVE/REJECT: keduanya satu keputusan yang
     * sama-sama milik FOP saja (keputusan user K4) — dipisah dua permission
     * cuma membuka kemungkinan role memegang setengahnya. Lihat
     * docs/plan/warehouse/analisa-review-penarikan-deac.md §3.3.
     */
    case REVIEW = 'review';

    /**
     * Menulis komentar pada laporan (CS/BD ikut memantau tanpa hak
     * memutuskan). SENGAJA bukan CREATE: `x.create` lazimnya membuat
     * entitas utama fitur, padahal di sini cuma menambah catatan.
     */
    case COMMENT = 'comment';

    /**
     * Bertindak atas tiket pra-FOP walau bukan pemegangnya (mis. NOC memproses
     * tiket yang masih di meja Helpdesk). SENGAJA bukan bagian UPDATE: UPDATE
     * cuma gerbang fitur, ini gerbang kepemilikan tiket.
     */
    case ACT_ANY = 'act_any';

    /**
     * Mengusulkan teknisi + tanggal yang nanti DIPUTUSKAN pihak lain (NOC
     * merekomendasikan saat Assign FOP, FOP meninjau lewat `fop_tasks.review`).
     * SENGAJA bukan ASSIGN: perekomendasi tidak pernah menjadwalkan sendiri —
     * docs/plan/fop/rancangan-rekomendasi-teknisi-noc.md.
     */
    case RECOMMEND = 'recommend';
}
