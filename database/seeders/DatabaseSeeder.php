<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(PonorogoRegionSeeder::class);
        $this->call(MadiunRegionSeeder::class);
        $this->call(PacitanRegionSeeder::class);
        $this->call(SubscriptionStatusSeeder::class);
        $this->call(InternetPackageSeeder::class);
        $this->call(FeatureSeeder::class);
        $this->call(ActionSeeder::class);
        $this->call(RoleSeeder::class);
        $this->call(PermissionSeeder::class);
        $this->call(SlaTimelineFeatureSeeder::class);
        $this->call(RolePermissionSeeder::class);
        $this->call(RoleAssignmentFeatureSeeder::class); // Izin "Tetapkan Role" per role (users_assign_role.*.assign)
        $this->call(UserSeeder::class);
        $this->call(WorkflowTransitionPermissionSeeder::class);
        $this->call(TaskFeatureSeeder::class);
        $this->call(PackageSlaSettingSeeder::class); // UNTUK MENGATUR DURASI SLA TIAP PACKAGE
        $this->call(SlaTimelineFeatureSeeder::class); // UNTUK MENGATUR Timeline SLA TIAP TUGAS / RBAC
        $this->call(TicketFeatureSeeder::class); // Ticketing + Worksheet/Dashboard NOC
        $this->call(TicketIssueCategoryFeatureSeeder::class);
        $this->call(ItemFeatureSeeder::class); // Master Barang/Material
        $this->call(ItemCategoryFeatureSeeder::class); // Master Kategori Barang
        $this->call(WorkToolFeatureSeeder::class); // Master Alat Kerja
        $this->call(BankAccountFeatureSeeder::class); // Master Rekening Bank (ADHOC-95)
        $this->call(QrFeatureSeeder::class); // QR Pelanggan (Fase 1) Permission QR
        $this->call(WarehouseFeatureSeeder::class); // Gudang/Inventory (ADHOC-54, Fase 1)
        $this->call(FopAnalyticsFeatureSeeder::class);
        $this->call(NetworkNodeTypeSeeder::class); // Master Tipe Node Jaringan (ODC/ODP/dll + flag perilaku)
        $this->call(CustomerAcquisitionFeatureSeeder::class); // Customer Acquisition (Busdev) - Pelanggan Aktif < 30 Hari
        $this->call(BusinessDevelopmentVerificationFeatureSeeder::class); // Antrean Menunggu Verifikasi BD (pelanggan Bisnis pra-ACTIVE)
        $this->call(CustomerRegistrationVerificationFeatureSeeder::class); // Antrean Verifikasi Registrasi (ADHOC-73)
        $this->call(BusinessDevelopmentFeatureSeeder::class); // agents/package_restrictions/sales_omset_dashboard/business_customers (Skema 1-3, 2026-09-12)
        $this->call(CustomerTerminationReasonFeatureSeeder::class); // Master Alasan Putus Langganan (ADHOC-69)
        $this->call(BillingWaiverFeatureSeeder::class); // Pembebasan Tagihan Periode (ADHOC-87)
        $this->call(CustomerBalanceFeatureSeeder::class); // Saldo Pelanggan — Bayar di Muka + Auto-Pakai (ADHOC-92)
        $this->call(CustomerCableCrossingFeatureSeeder::class); // Kabel Melintang Jalan (ADHOC-205)
        $this->call(CreqBillingVerificationFeatureSeeder::class); // Antrean Verifikasi Biaya C-REQ (docs/plan/task-teknisi/rancangan-biaya-creq-verifikasi-cs.md)
        $this->call(DeviceRetrievalReviewFeatureSeeder::class); // Review Penarikan Alat DEAC gagal (docs/plan/warehouse/analisa-review-penarikan-deac.md)
        $this->call(CableOverageFeatureSeeder::class); // Pengaturan Over Kabel (ADHOC-334)
        $this->call(ReceiptSettingFeatureSeeder::class); // Pengaturan Kwitansi (ADHOC-335)
        $this->call(IsolirPaymentClaimFeatureSeeder::class); // Klaim Bayar NOC (2026-11-30)
        $this->call(CustomerTimelineFeatureSeeder::class); // Koreksi Tanggal Tahapan (ADHOC-342) — grant CS/Admin/NOC
        $this->call(RolePermissionSeeder::class); // re-run biar permission ticket_*/items.*/item_categories.*/work_tools.*/customers.qr.*/warehouse*.*/fop_analytics.*/customer_acquisitions.*/agents.*/package_restrictions.*/sales_omset_dashboard.*/customer_registration_verification.*/termination_reasons.*/billing_waivers.*/customer_balance.*/creq_billing_verification.* ke-sync ke owner
        $this->call(ManualFeatureSeeder::class); // Idempotent; tidak mengubah matriks izin role
        $this->call(ManualArticleSeeder::class); // Artikel awal Infrastruktur; tidak menimpa revisi admin
        $this->call(TicketIssueCategorySeeder::class); // DATA CONTOH — ganti sebelum go-live
        $this->call(ItemCategorySeeder::class); // Kategori tambahan non-system (modem_ont, router_gateway) — sebelum ItemSeeder, dirujuk barangnya
        $this->call(ItemSeeder::class); // Isi awal master barang — tambah sisanya lewat Master Data
        $this->call(WorkToolSeeder::class); // Isi awal master alat kerja

        // $this->call(CustomerSeeder::class);
        // $this->call(MasterPopSeeder::class);
        // $this->call(WarehouseExampleSeeder::class);
        // $this->call(NetworkInventoryExampleSeeder::class); // Contoh data Inventaris Infrastruktur (ADHOC-167)

        // $this->call(TechnicianSeeder::class);
        // $this->call(PicGudangSeeder::class); // Demo PIC Gudang Jetis & Sandya (ADHOC-120), WAJIB setelah RoleSeeder/RolePermissionSeeder
        // $this->call(SalesSeeder::class); // User demo role Sales — buat coba Skip Survey saat Registrasi
        // $this->call(BusinessCustomerSeeder::class); // Data List Pelanggan Bisnis (7 pelanggan dari docs/plan/bussiness-development/tabel_paket_bisnis.md) — WAJIB setelah ItemCategorySeeder & CustomerAcquisitionFeatureSeeder
        // $this->call(BusinessDevelopmentSeeder::class); // Data demo Busdev: Restriksi Paket, Master Agent, Omset Sales (Skema 1-3) — reuse Sales/Teknisi di atas, WAJIB setelah keduanya
        // $this->call(FopSeeder::class);
        // $this->call(KolektorSeeder::class);
        // $this->call(AdminGudangPusatSeeder::class);
        // $this->call(AdminGudangCabangSeeder::class);
        // $this->call(NocSeeder::class);
        // $this->call(HelpdeskSeeder::class);

        // User::factory(10)->create();

    }
}
