<?php

namespace Database\Seeders;

use App\Enums\FeatureType;
use App\Models\Feature;
use Illuminate\Database\Seeder;

class FeatureSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // 1. Root Features
        $features = [
            [
                'code' => 'manuals',
                'name' => 'Pusat Panduan',
                'type' => FeatureType::ROOT,
                'sort_order' => 30,
            ],
            [
                'code' => 'dashboard',
                'name' => 'Dashboard',
                'type' => FeatureType::ROOT,
                'sort_order' => 1,
            ],
            // Blok Master Data (sort_order 2-7) sengaja dibikin nyambung berurutan,
            // niru urutan tampil grup dropdown "Master Data" di sidebar:
            // Wilayah -> POP/Cabang -> Distribusi -> Paket Internet -> Status Pelanggan -> Timeline SLA
            // (Timeline SLA sort_order-nya di-set di SlaTimelineFeatureSeeder.php, harus 7).
            [
                'code' => 'master_wilayah',
                'name' => 'Master Data Wilayah',
                'type' => FeatureType::ROOT,
                'sort_order' => 2,
            ],
            [
                'code' => 'pops',
                'name' => 'POP/Cabang',
                'type' => FeatureType::ROOT,
                'sort_order' => 3,
            ],
            [
                'code' => 'master_distribusi',
                'name' => 'Master Distribusi',
                'type' => FeatureType::ROOT,
                'sort_order' => 4,
            ],
            [
                'code' => 'packages',
                'name' => 'Paket Internet',
                'type' => FeatureType::ROOT,
                'sort_order' => 5,
            ],
            [
                'code' => 'master_status_pelanggan',
                'name' => 'Master Status Pelanggan',
                'type' => FeatureType::ROOT,
                'sort_order' => 6,
            ],
            [
                'code' => 'users',
                'name' => 'User Management',
                'type' => FeatureType::ROOT,
                'sort_order' => 8,
            ],
            [
                'code' => 'roles',
                'name' => 'Role & Permission',
                'type' => FeatureType::ROOT,
                'sort_order' => 9,
            ],
            [
                'code' => 'customers',
                'name' => 'Pelanggan',
                'type' => FeatureType::ROOT,
                'sort_order' => 10,
            ],
            [
                'code' => 'invoices',
                'name' => 'Tagihan',
                'type' => FeatureType::ROOT,
                'sort_order' => 11,
            ],
            [
                'code' => 'payments',
                'name' => 'Pembayaran',
                'type' => FeatureType::ROOT,
                'sort_order' => 12,
            ],
            [
                // Halaman kerja KOLEKTOR sendiri — permission SENDIRI, bukan
                // `customers.view`/`payments.create`. Kolektor cuma boleh baca
                // & menagih pelanggan yang ter-assign ke dirinya sendiri.
                'code' => 'kolektor',
                'name' => 'Worklist Kolektor',
                'type' => FeatureType::ROOT,
                'sort_order' => 12,
            ],
            [
                // Halaman kerja ADMIN atas para kolektor. Dipisah dari
                // 'kolektor' di atas karena beda audiens: yang satu dipakai
                // kolektor di lapangan, yang satu dipakai admin di kantor.
                // docs/plan/kolektor/analisa-alur-kolektor-2.0.md §9.
                'code' => 'collector_worksheet',
                'name' => 'Worksheet Admin (Kolektor)',
                'type' => FeatureType::ROOT,
                'sort_order' => 12,
            ],
            [
                // Halaman kerja KOLEKTOR atas agent-agentnya: assign pelanggan,
                // verifikasi setoran agent. Feature sendiri, bukan numpang
                // 'collector_worksheet': audiensnya kolektor, dan memberi
                // kolektor hak collector_worksheet.* berarti membuka halaman
                // kas kolektor lain. docs/plan/kolektor/rancangan-agent-penagih.md §8.
                'code' => 'agent_worksheet',
                'name' => 'Worksheet Agent (Kolektor)',
                'type' => FeatureType::ROOT,
                'sort_order' => 12,
            ],
            [
                // Setoran Kas Admin — satu tingkat DI ATAS setoran kolektor.
                // Feature sendiri, sengaja tidak menumpang
                // 'collector_worksheet': di sana admin yang memeriksa, di sini
                // admin yang DIPERIKSA. Menumpang berarti tiap admin yang boleh
                // memverifikasi kolektor otomatis boleh menutup setoran kasnya
                // sendiri.
                // docs/plan/kolektor/analisa-setoran-kas-admin.md §4.5.
                'code' => 'cash_deposit',
                'name' => 'Setoran Kas (Admin → Owner/Bank)',
                'type' => FeatureType::ROOT,
                'sort_order' => 12,
            ],
            [
                'code' => 'reports',
                'name' => 'Laporan',
                'type' => FeatureType::ROOT,
                'sort_order' => 13,
            ],
            [
                // Laporan Bulanan Admin Collector (ADHOC-90). Feature sendiri,
                // bukan numpang `reports.*`: audiensnya admin collector, bukan
                // semua yang boleh lihat laporan.
                'code' => 'collector_report',
                'name' => 'Laporan Bulanan Admin',
                'type' => FeatureType::ROOT,
                'sort_order' => 13,
            ],
            [
                // Rekonsiliasi "SN terjual belum ditagih" (rancangan
                // 2026-10-31, docs/plan/warehouse/
                // rancangan-modem-terjual-visibilitas-dan-rekonsiliasi.md
                // §5) — feature sendiri, bukan numpang 'reports.*': audiens
                // dibatasi (K1, lihat dokumen itu) owner/atasan/admin, bukan
                // semua yang boleh lihat laporan generik.
                'code' => 'modem_sale_reconciliation',
                'name' => 'Rekonsiliasi Modem Terjual',
                'type' => FeatureType::ROOT,
                'sort_order' => 13,
            ],
            [
                // Tabel "Bayar Wifi Cash" per kolektor — halaman terpisah dari
                // laporan bulanan admin (audiens & data beda), permission sendiri.
                'code' => 'collector_payment_report',
                'name' => 'Laporan Bayar Kolektor',
                'type' => FeatureType::ROOT,
                'sort_order' => 13,
            ],
            [
                // Dashboard Laporan CS (template Report-CS 2026.xlsx) —
                // halaman sendiri, bukan numpang reports.view.
                'code' => 'cs_report',
                'name' => 'Dashboard Laporan CS',
                'type' => FeatureType::ROOT,
                'sort_order' => 13,
            ],
            [
                'code' => 'cancel_categories',
                'name' => 'Master Kategori Cancel Registrasi',
                'type' => FeatureType::ROOT,
                'sort_order' => 29,
            ],
            [
                'code' => 'package_change_categories',
                'name' => 'Master Kategori Upgrade/Downgrade',
                'type' => FeatureType::ROOT,
                'sort_order' => 29,
            ],
            [
                'code' => 'audit_logs',
                'name' => 'Audit Log',
                'type' => FeatureType::ROOT,
                'sort_order' => 14,
            ],
            [
                'code' => 'fop_tasks',
                'name' => 'Tiket FOP — Perencanaan & Kategori',
                'type' => FeatureType::ROOT,
                'sort_order' => 15,
            ],
            // Root sendiri, sengaja dipisah dari 'customers' — sebelumnya nested
            // sebagai mini-feature anak 'customers.detail', jadi JS dependency
            // chaining di matrix.blade.php (checkbox anak auto-nyentang parent)
            // bikin role Teknisi yang cuma dikasih akses Survey/Pemasangan otomatis
            // ikut kebawa dapet customers.view + customers.detail.view (bisa lihat
            // List & Detail Pelanggan penuh lintas status). Kode permission
            // ('customers.detail.survey.view' dst) TIDAK berubah — kode permission
            // = feature.code + action.code, independen dari parent_id
            // (lihat PermissionGeneratorService::generate()), jadi route/controller/
            // config/rbac.php tidak perlu disentuh.
            [
                'code' => 'customers.detail.survey',
                'name' => 'Survey Pelanggan',
                'type' => FeatureType::ROOT,
                'sort_order' => 17,
            ],
            [
                'code' => 'customers.detail.installation',
                'name' => 'Pemasangan Pelanggan',
                'type' => FeatureType::ROOT,
                'sort_order' => 18,
            ],
        ];

        $rootFeatureIds = [];
        foreach ($features as $f) {
            $model = Feature::updateOrCreate(
                ['code' => $f['code']],
                [
                    'name' => $f['name'],
                    'type' => $f['type'],
                    'sort_order' => $f['sort_order'],
                    'is_active' => true,
                    'parent_id' => null,
                ]
            );
            $rootFeatureIds[$f['code']] = $model->id;
        }

        // 2. Sub Features of 'customers'
        $subFeatures = [
            [
                'parent_code' => 'customers',
                'code' => 'customers.import',
                'name' => 'Import Pelanggan',
                'type' => FeatureType::SUB_FEATURE,
                'sort_order' => 1,
            ],
            [
                'parent_code' => 'customers',
                'code' => 'customers.detail',
                'name' => 'Detail Pelanggan',
                'type' => FeatureType::SUB_FEATURE,
                'sort_order' => 2,
            ],
            [
                'parent_code' => 'customers',
                'code' => 'customers.terminated',
                'name' => 'List Pelanggan Putus',
                'type' => FeatureType::SUB_FEATURE,
                'sort_order' => 3,
            ],
            [
                'parent_code' => 'customers',
                'code' => 'customers.failed',
                'name' => 'List Pelanggan Gagal',
                'type' => FeatureType::SUB_FEATURE,
                'sort_order' => 4,
            ],
            [
                'parent_code' => 'customers',
                'code' => 'customers.isolir_queue',
                'name' => 'List Pelanggan Isolir',
                'type' => FeatureType::SUB_FEATURE,
                'sort_order' => 6,
            ],
            [
                // Klaim Bayar NOC (2026-11-30) — lihat config/rbac.php.
                'parent_code' => 'customers',
                'code' => 'customers.isolir_payment_claims',
                'name' => 'Klaim Bayar NOC (Isolir)',
                'type' => FeatureType::SUB_FEATURE,
                'sort_order' => 7,
            ],
            [
                // Request Upgrade/Downgrade paket (2026-11-30) — lihat config/rbac.php.
                'parent_code' => 'customers',
                'code' => 'customers.package_change_requests',
                'name' => 'Request Upgrade/Downgrade Paket',
                'type' => FeatureType::SUB_FEATURE,
                'sort_order' => 8,
            ],
            [
                // Kemampuan sempit di dalam form Registrasi (bukan halaman
                // sendiri) — Sales lompat tahap survey lapangan, isi data
                // survey langsung. Sub-feature sendiri (bukan numpang
                // customers.create) supaya bisa di-toggle independen lewat
                // Role Matrix.
                'parent_code' => 'customers',
                'code' => 'customers.registration',
                'name' => 'Registrasi — Skip Survey & Bypass',
                'type' => FeatureType::SUB_FEATURE,
                'sort_order' => 5,
            ],
        ];

        $subFeatureIds = [];
        foreach ($subFeatures as $sf) {
            $parentId = $rootFeatureIds[$sf['parent_code']] ?? null;
            $model = Feature::updateOrCreate(
                ['code' => $sf['code']],
                [
                    'name' => $sf['name'],
                    'type' => $sf['type'],
                    'sort_order' => $sf['sort_order'],
                    'is_active' => true,
                    'parent_id' => $parentId,
                ]
            );
            $subFeatureIds[$sf['code']] = $model->id;
        }

        // 3. Mini Features of 'customers.detail'
        $miniFeatures = [
            [
                'parent_code' => 'customers.detail',
                'code' => 'customers.detail.identity',
                'name' => 'Identitas Pelanggan',
                'type' => FeatureType::MINI_FEATURE,
                'sort_order' => 1,
            ],
            [
                'parent_code' => 'customers.detail',
                'code' => 'customers.detail.address',
                'name' => 'Alamat Pelanggan',
                'type' => FeatureType::MINI_FEATURE,
                'sort_order' => 2,
            ],
            [
                'parent_code' => 'customers.detail',
                'code' => 'customers.detail.packages',
                'name' => 'Paket & Layanan',
                'type' => FeatureType::MINI_FEATURE,
                'sort_order' => 3,
            ],
            [
                'parent_code' => 'customers.detail',
                'code' => 'customers.detail.devices',
                'name' => 'Perangkat Pelanggan',
                'type' => FeatureType::MINI_FEATURE,
                'sort_order' => 4,
            ],
            [
                'parent_code' => 'customers.detail',
                'code' => 'customers.detail.documents',
                'name' => 'Dokumen Pelanggan',
                'type' => FeatureType::MINI_FEATURE,
                'sort_order' => 5,
            ],
            // 'customers.detail.timeline' (ADHOC-342) ditanam di
            // CustomerTimelineFeatureSeeder — satu definisi, bukan dua.
        ];

        foreach ($miniFeatures as $mf) {
            $parentId = $subFeatureIds[$mf['parent_code']] ?? null;
            Feature::updateOrCreate(
                ['code' => $mf['code']],
                [
                    'name' => $mf['name'],
                    'type' => $mf['type'],
                    'sort_order' => $mf['sort_order'],
                    'is_active' => true,
                    'parent_id' => $parentId,
                ]
            );
        }
    }
}
