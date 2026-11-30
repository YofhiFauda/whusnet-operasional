-- MySQL dump 10.13  Distrib 8.0.46, for Linux (x86_64)
--
-- Host: localhost    Database: whusnet_operasional
-- ------------------------------------------------------
-- Server version	8.0.46

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!50503 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Table structure for table `actions`
--

DROP TABLE IF EXISTS `actions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `actions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `actions_code_unique` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `actions`
--

LOCK TABLES `actions` WRITE;
/*!40000 ALTER TABLE `actions` DISABLE KEYS */;
/*!40000 ALTER TABLE `actions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `agents`
--

DROP TABLE IF EXISTS `agents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `agents` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `phone` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `agents_code_unique` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `agents`
--

LOCK TABLES `agents` WRITE;
/*!40000 ALTER TABLE `agents` DISABLE KEYS */;
/*!40000 ALTER TABLE `agents` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `audit_logs`
--

DROP TABLE IF EXISTS `audit_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `audit_logs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned DEFAULT NULL,
  `module` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `action` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `auditable_type` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `auditable_id` bigint unsigned DEFAULT NULL,
  `old_values` json DEFAULT NULL,
  `new_values` json DEFAULT NULL,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_agent` text COLLATE utf8mb4_unicode_ci,
  `idempotency_key` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `request_hash` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `audit_logs_user_id_foreign` (`user_id`),
  KEY `audit_logs_auditable_idx` (`auditable_type`,`auditable_id`,`created_at`),
  KEY `audit_logs_module_action_idx` (`module`,`action`,`created_at`),
  KEY `audit_logs_created_at_idx` (`created_at`),
  KEY `audit_logs_idempotency_key_request_hash_index` (`idempotency_key`,`request_hash`),
  CONSTRAINT `audit_logs_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=49 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `audit_logs`
--

LOCK TABLES `audit_logs` WRITE;
/*!40000 ALTER TABLE `audit_logs` DISABLE KEYS */;
INSERT INTO `audit_logs` VALUES (1,NULL,'Master Fitur RBAC','create','App\\Models\\Feature',1,NULL,'{\"id\": 1, \"code\": \"manuals\", \"name\": \"Pusat Panduan\", \"type\": \"root\", \"is_active\": true, \"parent_id\": null, \"sort_order\": 30}','127.0.0.1','Symfony',NULL,NULL,'2026-11-26 15:49:02'),(2,NULL,'Master Fitur RBAC','create','App\\Models\\Feature',2,NULL,'{\"id\": 2, \"code\": \"dashboard\", \"name\": \"Dashboard\", \"type\": \"root\", \"is_active\": true, \"parent_id\": null, \"sort_order\": 1}','127.0.0.1','Symfony',NULL,NULL,'2026-11-26 15:49:02'),(3,NULL,'Master Fitur RBAC','create','App\\Models\\Feature',3,NULL,'{\"id\": 3, \"code\": \"master_wilayah\", \"name\": \"Master Data Wilayah\", \"type\": \"root\", \"is_active\": true, \"parent_id\": null, \"sort_order\": 2}','127.0.0.1','Symfony',NULL,NULL,'2026-11-26 15:49:02'),(4,NULL,'Master Fitur RBAC','create','App\\Models\\Feature',4,NULL,'{\"id\": 4, \"code\": \"pops\", \"name\": \"POP/Cabang\", \"type\": \"root\", \"is_active\": true, \"parent_id\": null, \"sort_order\": 3}','127.0.0.1','Symfony',NULL,NULL,'2026-11-26 15:49:02'),(5,NULL,'Master Fitur RBAC','create','App\\Models\\Feature',5,NULL,'{\"id\": 5, \"code\": \"master_distribusi\", \"name\": \"Master Distribusi\", \"type\": \"root\", \"is_active\": true, \"parent_id\": null, \"sort_order\": 4}','127.0.0.1','Symfony',NULL,NULL,'2026-11-26 15:49:02'),(6,NULL,'Master Fitur RBAC','create','App\\Models\\Feature',6,NULL,'{\"id\": 6, \"code\": \"packages\", \"name\": \"Paket Internet\", \"type\": \"root\", \"is_active\": true, \"parent_id\": null, \"sort_order\": 5}','127.0.0.1','Symfony',NULL,NULL,'2026-11-26 15:49:02'),(7,NULL,'Master Fitur RBAC','create','App\\Models\\Feature',7,NULL,'{\"id\": 7, \"code\": \"master_status_pelanggan\", \"name\": \"Master Status Pelanggan\", \"type\": \"root\", \"is_active\": true, \"parent_id\": null, \"sort_order\": 6}','127.0.0.1','Symfony',NULL,NULL,'2026-11-26 15:49:02'),(8,NULL,'Master Fitur RBAC','create','App\\Models\\Feature',8,NULL,'{\"id\": 8, \"code\": \"users\", \"name\": \"User Management\", \"type\": \"root\", \"is_active\": true, \"parent_id\": null, \"sort_order\": 8}','127.0.0.1','Symfony',NULL,NULL,'2026-11-26 15:49:02'),(9,NULL,'Master Fitur RBAC','create','App\\Models\\Feature',9,NULL,'{\"id\": 9, \"code\": \"roles\", \"name\": \"Role & Permission\", \"type\": \"root\", \"is_active\": true, \"parent_id\": null, \"sort_order\": 9}','127.0.0.1','Symfony',NULL,NULL,'2026-11-26 15:49:02'),(10,NULL,'Master Fitur RBAC','create','App\\Models\\Feature',10,NULL,'{\"id\": 10, \"code\": \"customers\", \"name\": \"Pelanggan\", \"type\": \"root\", \"is_active\": true, \"parent_id\": null, \"sort_order\": 10}','127.0.0.1','Symfony',NULL,NULL,'2026-11-26 15:49:02'),(11,NULL,'Master Fitur RBAC','create','App\\Models\\Feature',11,NULL,'{\"id\": 11, \"code\": \"invoices\", \"name\": \"Tagihan\", \"type\": \"root\", \"is_active\": true, \"parent_id\": null, \"sort_order\": 11}','127.0.0.1','Symfony',NULL,NULL,'2026-11-26 15:49:02'),(12,NULL,'Master Fitur RBAC','create','App\\Models\\Feature',12,NULL,'{\"id\": 12, \"code\": \"payments\", \"name\": \"Pembayaran\", \"type\": \"root\", \"is_active\": true, \"parent_id\": null, \"sort_order\": 12}','127.0.0.1','Symfony',NULL,NULL,'2026-11-26 15:49:02'),(13,NULL,'Master Fitur RBAC','create','App\\Models\\Feature',13,NULL,'{\"id\": 13, \"code\": \"kolektor\", \"name\": \"Worklist Kolektor\", \"type\": \"root\", \"is_active\": true, \"parent_id\": null, \"sort_order\": 12}','127.0.0.1','Symfony',NULL,NULL,'2026-11-26 15:49:02'),(14,NULL,'Master Fitur RBAC','create','App\\Models\\Feature',14,NULL,'{\"id\": 14, \"code\": \"collector_worksheet\", \"name\": \"Worksheet Admin (Kolektor)\", \"type\": \"root\", \"is_active\": true, \"parent_id\": null, \"sort_order\": 12}','127.0.0.1','Symfony',NULL,NULL,'2026-11-26 15:49:02'),(15,NULL,'Master Fitur RBAC','create','App\\Models\\Feature',15,NULL,'{\"id\": 15, \"code\": \"cash_deposit\", \"name\": \"Setoran Kas (Admin → Owner/Bank)\", \"type\": \"root\", \"is_active\": true, \"parent_id\": null, \"sort_order\": 12}','127.0.0.1','Symfony',NULL,NULL,'2026-11-26 15:49:02'),(16,NULL,'Master Fitur RBAC','create','App\\Models\\Feature',16,NULL,'{\"id\": 16, \"code\": \"reports\", \"name\": \"Laporan\", \"type\": \"root\", \"is_active\": true, \"parent_id\": null, \"sort_order\": 13}','127.0.0.1','Symfony',NULL,NULL,'2026-11-26 15:49:02'),(17,NULL,'Master Fitur RBAC','create','App\\Models\\Feature',17,NULL,'{\"id\": 17, \"code\": \"collector_report\", \"name\": \"Laporan Bulanan Admin\", \"type\": \"root\", \"is_active\": true, \"parent_id\": null, \"sort_order\": 13}','127.0.0.1','Symfony',NULL,NULL,'2026-11-26 15:49:02'),(18,NULL,'Master Fitur RBAC','create','App\\Models\\Feature',18,NULL,'{\"id\": 18, \"code\": \"modem_sale_reconciliation\", \"name\": \"Rekonsiliasi Modem Terjual\", \"type\": \"root\", \"is_active\": true, \"parent_id\": null, \"sort_order\": 13}','127.0.0.1','Symfony',NULL,NULL,'2026-11-26 15:49:02'),(19,NULL,'Master Fitur RBAC','create','App\\Models\\Feature',19,NULL,'{\"id\": 19, \"code\": \"collector_payment_report\", \"name\": \"Laporan Bayar Kolektor\", \"type\": \"root\", \"is_active\": true, \"parent_id\": null, \"sort_order\": 13}','127.0.0.1','Symfony',NULL,NULL,'2026-11-26 15:49:02'),(20,NULL,'Master Fitur RBAC','create','App\\Models\\Feature',20,NULL,'{\"id\": 20, \"code\": \"audit_logs\", \"name\": \"Audit Log\", \"type\": \"root\", \"is_active\": true, \"parent_id\": null, \"sort_order\": 14}','127.0.0.1','Symfony',NULL,NULL,'2026-11-26 15:49:02'),(21,NULL,'Master Fitur RBAC','create','App\\Models\\Feature',21,NULL,'{\"id\": 21, \"code\": \"fop_tasks\", \"name\": \"Tiket FOP — Perencanaan & Kategori\", \"type\": \"root\", \"is_active\": true, \"parent_id\": null, \"sort_order\": 15}','127.0.0.1','Symfony',NULL,NULL,'2026-11-26 15:49:02'),(22,NULL,'Master Fitur RBAC','create','App\\Models\\Feature',22,NULL,'{\"id\": 22, \"code\": \"customers.detail.survey\", \"name\": \"Survey Pelanggan\", \"type\": \"root\", \"is_active\": true, \"parent_id\": null, \"sort_order\": 17}','127.0.0.1','Symfony',NULL,NULL,'2026-11-26 15:49:02'),(23,NULL,'Master Fitur RBAC','create','App\\Models\\Feature',23,NULL,'{\"id\": 23, \"code\": \"customers.detail.installation\", \"name\": \"Pemasangan Pelanggan\", \"type\": \"root\", \"is_active\": true, \"parent_id\": null, \"sort_order\": 18}','127.0.0.1','Symfony',NULL,NULL,'2026-11-26 15:49:02'),(24,NULL,'Master Fitur RBAC','create','App\\Models\\Feature',24,NULL,'{\"id\": 24, \"code\": \"customers.import\", \"name\": \"Import Pelanggan\", \"type\": \"sub_feature\", \"is_active\": true, \"parent_id\": 10, \"sort_order\": 1}','127.0.0.1','Symfony',NULL,NULL,'2026-11-26 15:49:02'),(25,NULL,'Master Fitur RBAC','create','App\\Models\\Feature',25,NULL,'{\"id\": 25, \"code\": \"customers.detail\", \"name\": \"Detail Pelanggan\", \"type\": \"sub_feature\", \"is_active\": true, \"parent_id\": 10, \"sort_order\": 2}','127.0.0.1','Symfony',NULL,NULL,'2026-11-26 15:49:02'),(26,NULL,'Master Fitur RBAC','create','App\\Models\\Feature',26,NULL,'{\"id\": 26, \"code\": \"customers.terminated\", \"name\": \"List Pelanggan Putus\", \"type\": \"sub_feature\", \"is_active\": true, \"parent_id\": 10, \"sort_order\": 3}','127.0.0.1','Symfony',NULL,NULL,'2026-11-26 15:49:02'),(27,NULL,'Master Fitur RBAC','create','App\\Models\\Feature',27,NULL,'{\"id\": 27, \"code\": \"customers.failed\", \"name\": \"List Pelanggan Gagal\", \"type\": \"sub_feature\", \"is_active\": true, \"parent_id\": 10, \"sort_order\": 4}','127.0.0.1','Symfony',NULL,NULL,'2026-11-26 15:49:02'),(28,NULL,'Master Fitur RBAC','create','App\\Models\\Feature',28,NULL,'{\"id\": 28, \"code\": \"customers.isolir_queue\", \"name\": \"List Pelanggan Isolir\", \"type\": \"sub_feature\", \"is_active\": true, \"parent_id\": 10, \"sort_order\": 6}','127.0.0.1','Symfony',NULL,NULL,'2026-11-26 15:49:02'),(29,NULL,'Master Fitur RBAC','create','App\\Models\\Feature',29,NULL,'{\"id\": 29, \"code\": \"customers.registration\", \"name\": \"Registrasi — Skip Survey & Bypass\", \"type\": \"sub_feature\", \"is_active\": true, \"parent_id\": 10, \"sort_order\": 5}','127.0.0.1','Symfony',NULL,NULL,'2026-11-26 15:49:02'),(30,NULL,'Master Fitur RBAC','create','App\\Models\\Feature',30,NULL,'{\"id\": 30, \"code\": \"customers.detail.identity\", \"name\": \"Identitas Pelanggan\", \"type\": \"mini_feature\", \"is_active\": true, \"parent_id\": 25, \"sort_order\": 1}','127.0.0.1','Symfony',NULL,NULL,'2026-11-26 15:49:02'),(31,NULL,'Master Fitur RBAC','create','App\\Models\\Feature',31,NULL,'{\"id\": 31, \"code\": \"customers.detail.address\", \"name\": \"Alamat Pelanggan\", \"type\": \"mini_feature\", \"is_active\": true, \"parent_id\": 25, \"sort_order\": 2}','127.0.0.1','Symfony',NULL,NULL,'2026-11-26 15:49:02'),(32,NULL,'Master Fitur RBAC','create','App\\Models\\Feature',32,NULL,'{\"id\": 32, \"code\": \"customers.detail.packages\", \"name\": \"Paket & Layanan\", \"type\": \"mini_feature\", \"is_active\": true, \"parent_id\": 25, \"sort_order\": 3}','127.0.0.1','Symfony',NULL,NULL,'2026-11-26 15:49:02'),(33,NULL,'Master Fitur RBAC','create','App\\Models\\Feature',33,NULL,'{\"id\": 33, \"code\": \"customers.detail.devices\", \"name\": \"Perangkat Pelanggan\", \"type\": \"mini_feature\", \"is_active\": true, \"parent_id\": 25, \"sort_order\": 4}','127.0.0.1','Symfony',NULL,NULL,'2026-11-26 15:49:02'),(34,NULL,'Master Fitur RBAC','create','App\\Models\\Feature',34,NULL,'{\"id\": 34, \"code\": \"customers.detail.documents\", \"name\": \"Dokumen Pelanggan\", \"type\": \"mini_feature\", \"is_active\": true, \"parent_id\": 25, \"sort_order\": 5}','127.0.0.1','Symfony',NULL,NULL,'2026-11-26 15:49:02'),(35,NULL,'Master Fitur RBAC','create','App\\Models\\Feature',35,NULL,'{\"id\": 35, \"code\": \"tasks\", \"name\": \"Eksekusi Task — Penjadwalan, Checklist & Quality Gate\", \"type\": \"root\", \"is_active\": true, \"parent_id\": null, \"sort_order\": 16}','127.0.0.1','Symfony',NULL,NULL,'2026-11-26 15:49:02'),(36,NULL,'Master Fitur RBAC','create','App\\Models\\Feature',36,NULL,'{\"id\": 36, \"code\": \"tasks.fop\", \"name\": \"Aksi FOP (Koordinator Lapangan)\", \"type\": \"sub_feature\", \"is_active\": true, \"parent_id\": 35, \"sort_order\": 1}','127.0.0.1','Symfony',NULL,NULL,'2026-11-26 15:49:03'),(37,NULL,'Master Fitur RBAC','create','App\\Models\\Feature',37,NULL,'{\"id\": 37, \"code\": \"tasks.teknisi\", \"name\": \"Aksi Teknisi (Eksekutor Lapangan)\", \"type\": \"sub_feature\", \"is_active\": true, \"parent_id\": 35, \"sort_order\": 2}','127.0.0.1','Symfony',NULL,NULL,'2026-11-26 15:49:03'),(38,NULL,'Master Permission RBAC','create','App\\Models\\Permission',1,NULL,'{\"id\": 1, \"code\": \"task.view.all\", \"name\": \"Lihat Semua Task\", \"feature_id\": 36}','127.0.0.1','Symfony',NULL,NULL,'2026-11-26 15:49:03'),(39,NULL,'Master Permission RBAC','create','App\\Models\\Permission',2,NULL,'{\"id\": 2, \"code\": \"task.lookup\", \"name\": \"Pencarian Pelanggan & Cek Konflik\", \"feature_id\": 36}','127.0.0.1','Symfony',NULL,NULL,'2026-11-26 15:49:03'),(40,NULL,'Master Permission RBAC','create','App\\Models\\Permission',3,NULL,'{\"id\": 3, \"code\": \"task.manage\", \"name\": \"Mengubah Detail & Jadwal Tugas\", \"feature_id\": 36}','127.0.0.1','Symfony',NULL,NULL,'2026-11-26 15:49:03'),(41,NULL,'Master Permission RBAC','create','App\\Models\\Permission',4,NULL,'{\"id\": 4, \"code\": \"task.edit.type\", \"name\": \"Ubah Kategori Task\", \"feature_id\": 36}','127.0.0.1','Symfony',NULL,NULL,'2026-11-26 15:49:03'),(42,NULL,'Master Permission RBAC','create','App\\Models\\Permission',5,NULL,'{\"id\": 5, \"code\": \"task.cancel\", \"name\": \"Batalkan Task\", \"feature_id\": 36}','127.0.0.1','Symfony',NULL,NULL,'2026-11-26 15:49:03'),(43,NULL,'Master Permission RBAC','create','App\\Models\\Permission',6,NULL,'{\"id\": 6, \"code\": \"task.assign.team\", \"name\": \"Assign Tim\", \"feature_id\": 36}','127.0.0.1','Symfony',NULL,NULL,'2026-11-26 15:49:03'),(44,NULL,'Master Permission RBAC','create','App\\Models\\Permission',7,NULL,'{\"id\": 7, \"code\": \"task.conflict.override\", \"name\": \"Override Konflik\", \"feature_id\": 36}','127.0.0.1','Symfony',NULL,NULL,'2026-11-26 15:49:03'),(45,NULL,'Master Permission RBAC','create','App\\Models\\Permission',8,NULL,'{\"id\": 8, \"code\": \"task.reject\", \"name\": \"Tolak Task\", \"feature_id\": 36}','127.0.0.1','Symfony',NULL,NULL,'2026-11-26 15:49:03'),(46,NULL,'Master Permission RBAC','create','App\\Models\\Permission',9,NULL,'{\"id\": 9, \"code\": \"task.approve\", \"name\": \"Setujui Task\", \"feature_id\": 36}','127.0.0.1','Symfony',NULL,NULL,'2026-11-26 15:49:03'),(47,NULL,'Master Permission RBAC','create','App\\Models\\Permission',10,NULL,'{\"id\": 10, \"code\": \"task.view.own\", \"name\": \"Lihat Task Sendiri\", \"feature_id\": 37}','127.0.0.1','Symfony',NULL,NULL,'2026-11-26 15:49:03'),(48,NULL,'Master Permission RBAC','create','App\\Models\\Permission',11,NULL,'{\"id\": 11, \"code\": \"task.execute\", \"name\": \"Menjalankan & Melaporkan Tugas Lapangan (Teknisi)\", \"feature_id\": 37}','127.0.0.1','Symfony',NULL,NULL,'2026-11-26 15:49:03');
/*!40000 ALTER TABLE `audit_logs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bank_accounts`
--

DROP TABLE IF EXISTS `bank_accounts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `bank_accounts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `bank_name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `account_number` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `account_holder_name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `label` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `bank_accounts_bank_name_account_number_unique` (`bank_name`,`account_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bank_accounts`
--

LOCK TABLES `bank_accounts` WRITE;
/*!40000 ALTER TABLE `bank_accounts` DISABLE KEYS */;
/*!40000 ALTER TABLE `bank_accounts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `branch_inventory_sale_lines`
--

DROP TABLE IF EXISTS `branch_inventory_sale_lines`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `branch_inventory_sale_lines` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `branch_inventory_sale_id` bigint unsigned NOT NULL,
  `inventory_serial_id` bigint unsigned NOT NULL,
  `sale_price` decimal(12,2) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `branch_sale_serial_unique` (`branch_inventory_sale_id`,`inventory_serial_id`),
  KEY `branch_inventory_sale_lines_inventory_serial_id_foreign` (`inventory_serial_id`),
  CONSTRAINT `branch_inventory_sale_lines_branch_inventory_sale_id_foreign` FOREIGN KEY (`branch_inventory_sale_id`) REFERENCES `branch_inventory_sales` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `branch_inventory_sale_lines_inventory_serial_id_foreign` FOREIGN KEY (`inventory_serial_id`) REFERENCES `inventory_serials` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `branch_inventory_sale_lines`
--

LOCK TABLES `branch_inventory_sale_lines` WRITE;
/*!40000 ALTER TABLE `branch_inventory_sale_lines` DISABLE KEYS */;
/*!40000 ALTER TABLE `branch_inventory_sale_lines` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `branch_inventory_sales`
--

DROP TABLE IF EXISTS `branch_inventory_sales`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `branch_inventory_sales` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `reference_number` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `inventory_transfer_id` bigint unsigned NOT NULL,
  `from_pop_id` bigint unsigned NOT NULL,
  `to_pop_id` bigint unsigned NOT NULL,
  `posted_total` decimal(16,2) NOT NULL DEFAULT '0.00',
  `payment_status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'not_tracked',
  `posted_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `branch_inventory_sales_reference_number_unique` (`reference_number`),
  UNIQUE KEY `branch_inventory_sales_inventory_transfer_id_unique` (`inventory_transfer_id`),
  KEY `branch_inventory_sales_created_by_foreign` (`created_by`),
  KEY `branch_inventory_sales_from_pop_id_created_at_index` (`from_pop_id`,`created_at`),
  KEY `branch_inventory_sales_to_pop_id_created_at_index` (`to_pop_id`,`created_at`),
  CONSTRAINT `branch_inventory_sales_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `branch_inventory_sales_from_pop_id_foreign` FOREIGN KEY (`from_pop_id`) REFERENCES `pops` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `branch_inventory_sales_inventory_transfer_id_foreign` FOREIGN KEY (`inventory_transfer_id`) REFERENCES `inventory_transfers` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `branch_inventory_sales_to_pop_id_foreign` FOREIGN KEY (`to_pop_id`) REFERENCES `pops` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `branch_inventory_sales`
--

LOCK TABLES `branch_inventory_sales` WRITE;
/*!40000 ALTER TABLE `branch_inventory_sales` DISABLE KEYS */;
/*!40000 ALTER TABLE `branch_inventory_sales` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `cache`
--

DROP TABLE IF EXISTS `cache`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cache` (
  `key` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `value` mediumtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `expiration` bigint NOT NULL,
  PRIMARY KEY (`key`),
  KEY `cache_expiration_index` (`expiration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `cache`
--

LOCK TABLES `cache` WRITE;
/*!40000 ALTER TABLE `cache` DISABLE KEYS */;
/*!40000 ALTER TABLE `cache` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `cache_locks`
--

DROP TABLE IF EXISTS `cache_locks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cache_locks` (
  `key` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `owner` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `expiration` bigint NOT NULL,
  PRIMARY KEY (`key`),
  KEY `cache_locks_expiration_index` (`expiration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `cache_locks`
--

LOCK TABLES `cache_locks` WRITE;
/*!40000 ALTER TABLE `cache_locks` DISABLE KEYS */;
/*!40000 ALTER TABLE `cache_locks` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `cash_deposits`
--

DROP TABLE IF EXISTS `cash_deposits`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cash_deposits` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `deposit_number` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `depositor_id` bigint unsigned DEFAULT NULL,
  `pop_id` bigint unsigned DEFAULT NULL,
  `status` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `declared_amount` decimal(12,2) NOT NULL DEFAULT '0.00',
  `difference` decimal(12,2) NOT NULL DEFAULT '0.00',
  `note` text COLLATE utf8mb4_unicode_ci,
  `channel` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `bank_name` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `account_number` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reference_no` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `proof_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `submitted_at` timestamp NULL DEFAULT NULL,
  `verified_by` bigint unsigned DEFAULT NULL,
  `verified_at` timestamp NULL DEFAULT NULL,
  `written_off_by` bigint unsigned DEFAULT NULL,
  `written_off_at` timestamp NULL DEFAULT NULL,
  `write_off_reason` text COLLATE utf8mb4_unicode_ci,
  `idempotency_key` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `cash_deposits_deposit_number_unique` (`deposit_number`),
  UNIQUE KEY `cash_deposits_idempotency_key_unique` (`idempotency_key`),
  KEY `cash_deposits_verified_by_foreign` (`verified_by`),
  KEY `cash_deposits_written_off_by_foreign` (`written_off_by`),
  KEY `cash_deposits_depositor_id_status_index` (`depositor_id`,`status`),
  KEY `cash_deposits_pop_id_status_index` (`pop_id`,`status`),
  CONSTRAINT `cash_deposits_depositor_id_foreign` FOREIGN KEY (`depositor_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `cash_deposits_pop_id_foreign` FOREIGN KEY (`pop_id`) REFERENCES `pops` (`id`) ON DELETE SET NULL,
  CONSTRAINT `cash_deposits_verified_by_foreign` FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `cash_deposits_written_off_by_foreign` FOREIGN KEY (`written_off_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `cash_deposits`
--

LOCK TABLES `cash_deposits` WRITE;
/*!40000 ALTER TABLE `cash_deposits` DISABLE KEYS */;
INSERT INTO `cash_deposits` VALUES (1,'SETKAS-0000-0000',NULL,NULL,'saldo_awal',0.00,0.00,'Titik nol pencatatan kas. Transaksi sebelum 26/11/2026 tidak pernah tercatat di sistem, jadi tidak dihitung sebagai kewajiban setor.',NULL,NULL,NULL,NULL,NULL,'2026-11-26 15:49:54',NULL,NULL,NULL,NULL,NULL,NULL,'2026-11-26 15:49:54','2026-11-26 15:49:54');
/*!40000 ALTER TABLE `cash_deposits` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `cities`
--

DROP TABLE IF EXISTS `cities`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cities` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `cities_name_unique` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `cities`
--

LOCK TABLES `cities` WRITE;
/*!40000 ALTER TABLE `cities` DISABLE KEYS */;
/*!40000 ALTER TABLE `cities` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `collector_deposits`
--

DROP TABLE IF EXISTS `collector_deposits`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `collector_deposits` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `deposit_number` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `collector_id` bigint unsigned NOT NULL,
  `pop_id` bigint unsigned DEFAULT NULL,
  `status` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'menunggu_verifikasi',
  `declared_amount` decimal(15,2) DEFAULT NULL,
  `difference` decimal(15,2) DEFAULT NULL,
  `settlement_amount` decimal(15,2) NOT NULL DEFAULT '0.00',
  `settled_amount` decimal(15,2) NOT NULL DEFAULT '0.00',
  `settles_deposit_id` bigint unsigned DEFAULT NULL,
  `cash_deposit_id` bigint unsigned DEFAULT NULL,
  `note` text COLLATE utf8mb4_unicode_ci,
  `submitted_at` timestamp NOT NULL,
  `verified_by` bigint unsigned DEFAULT NULL,
  `verified_at` timestamp NULL DEFAULT NULL,
  `written_off_by` bigint unsigned DEFAULT NULL,
  `written_off_at` timestamp NULL DEFAULT NULL,
  `write_off_reason` text COLLATE utf8mb4_unicode_ci,
  `idempotency_key` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `collector_deposits_deposit_number_unique` (`deposit_number`),
  UNIQUE KEY `collector_deposits_idempotency_key_unique` (`idempotency_key`),
  KEY `collector_deposits_pop_id_foreign` (`pop_id`),
  KEY `collector_deposits_settles_deposit_id_foreign` (`settles_deposit_id`),
  KEY `collector_deposits_verified_by_foreign` (`verified_by`),
  KEY `collector_deposits_written_off_by_foreign` (`written_off_by`),
  KEY `collector_deposits_collector_id_status_index` (`collector_id`,`status`),
  KEY `collector_deposits_status_index` (`status`),
  KEY `collector_deposits_cash_deposit_id_foreign` (`cash_deposit_id`),
  CONSTRAINT `collector_deposits_cash_deposit_id_foreign` FOREIGN KEY (`cash_deposit_id`) REFERENCES `cash_deposits` (`id`) ON DELETE SET NULL,
  CONSTRAINT `collector_deposits_collector_id_foreign` FOREIGN KEY (`collector_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `collector_deposits_pop_id_foreign` FOREIGN KEY (`pop_id`) REFERENCES `pops` (`id`) ON DELETE SET NULL,
  CONSTRAINT `collector_deposits_settles_deposit_id_foreign` FOREIGN KEY (`settles_deposit_id`) REFERENCES `collector_deposits` (`id`) ON DELETE SET NULL,
  CONSTRAINT `collector_deposits_verified_by_foreign` FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `collector_deposits_written_off_by_foreign` FOREIGN KEY (`written_off_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `collector_deposits`
--

LOCK TABLES `collector_deposits` WRITE;
/*!40000 ALTER TABLE `collector_deposits` DISABLE KEYS */;
/*!40000 ALTER TABLE `collector_deposits` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `collector_visits`
--

DROP TABLE IF EXISTS `collector_visits`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `collector_visits` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `collector_id` bigint unsigned NOT NULL,
  `customer_id` bigint unsigned NOT NULL,
  `pop_id` bigint unsigned DEFAULT NULL,
  `visited_at` date NOT NULL,
  `result` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `promised_date` date DEFAULT NULL,
  `note` text COLLATE utf8mb4_unicode_ci,
  `payment_id` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `collector_visits_unique_per_day` (`collector_id`,`customer_id`,`visited_at`),
  KEY `collector_visits_customer_id_foreign` (`customer_id`),
  KEY `collector_visits_pop_id_foreign` (`pop_id`),
  KEY `collector_visits_payment_id_foreign` (`payment_id`),
  KEY `collector_visits_collector_id_visited_at_index` (`collector_id`,`visited_at`),
  KEY `collector_visits_result_index` (`result`),
  CONSTRAINT `collector_visits_collector_id_foreign` FOREIGN KEY (`collector_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `collector_visits_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `collector_visits_payment_id_foreign` FOREIGN KEY (`payment_id`) REFERENCES `payments` (`id`) ON DELETE SET NULL,
  CONSTRAINT `collector_visits_pop_id_foreign` FOREIGN KEY (`pop_id`) REFERENCES `pops` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `collector_visits`
--

LOCK TABLES `collector_visits` WRITE;
/*!40000 ALTER TABLE `collector_visits` DISABLE KEYS */;
/*!40000 ALTER TABLE `collector_visits` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `customer_acquisitions`
--

DROP TABLE IF EXISTS `customer_acquisitions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `customer_acquisitions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `customer_id` bigint unsigned NOT NULL,
  `periode` varchar(7) COLLATE utf8mb4_unicode_ci NOT NULL,
  `verified_at` datetime NOT NULL,
  `installation_fee` decimal(15,2) DEFAULT NULL,
  `installation_fee_invoice_id` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `customer_acquisitions_customer_id_unique` (`customer_id`),
  KEY `customer_acquisitions_periode_index` (`periode`),
  KEY `customer_acquisitions_installation_fee_invoice_id_foreign` (`installation_fee_invoice_id`),
  CONSTRAINT `customer_acquisitions_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `customer_acquisitions_installation_fee_invoice_id_foreign` FOREIGN KEY (`installation_fee_invoice_id`) REFERENCES `invoices` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `customer_acquisitions`
--

LOCK TABLES `customer_acquisitions` WRITE;
/*!40000 ALTER TABLE `customer_acquisitions` DISABLE KEYS */;
/*!40000 ALTER TABLE `customer_acquisitions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `customer_additional_devices`
--

DROP TABLE IF EXISTS `customer_additional_devices`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `customer_additional_devices` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `customer_id` bigint unsigned NOT NULL,
  `device_type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `brand` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `model` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `serial_number` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `mac_address` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `technical_note` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `inventory_serial_id` bigint unsigned DEFAULT NULL,
  `status` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'terpasang',
  `retrieved_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `customer_additional_devices_customer_id_foreign` (`customer_id`),
  KEY `customer_additional_devices_inventory_serial_id_foreign` (`inventory_serial_id`),
  CONSTRAINT `customer_additional_devices_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `customer_additional_devices_inventory_serial_id_foreign` FOREIGN KEY (`inventory_serial_id`) REFERENCES `inventory_serials` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `customer_additional_devices`
--

LOCK TABLES `customer_additional_devices` WRITE;
/*!40000 ALTER TABLE `customer_additional_devices` DISABLE KEYS */;
/*!40000 ALTER TABLE `customer_additional_devices` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `customer_addresses`
--

DROP TABLE IF EXISTS `customer_addresses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `customer_addresses` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `customer_id` bigint unsigned NOT NULL,
  `old_region_id` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `old_branch_id` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `full_address` text COLLATE utf8mb4_unicode_ci,
  `province` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `city` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `district` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `village` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `city_id` bigint unsigned DEFAULT NULL,
  `district_id` bigint unsigned DEFAULT NULL,
  `village_id` bigint unsigned DEFAULT NULL,
  `latitude` decimal(10,7) DEFAULT NULL,
  `longitude` decimal(10,7) DEFAULT NULL,
  `house_photo` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `contract_photo` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `customer_addresses_customer_id_foreign` (`customer_id`),
  KEY `customer_addresses_city_id_foreign` (`city_id`),
  KEY `customer_addresses_district_id_foreign` (`district_id`),
  KEY `customer_addresses_village_id_foreign` (`village_id`),
  CONSTRAINT `customer_addresses_city_id_foreign` FOREIGN KEY (`city_id`) REFERENCES `cities` (`id`) ON DELETE SET NULL,
  CONSTRAINT `customer_addresses_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `customer_addresses_district_id_foreign` FOREIGN KEY (`district_id`) REFERENCES `districts` (`id`) ON DELETE SET NULL,
  CONSTRAINT `customer_addresses_village_id_foreign` FOREIGN KEY (`village_id`) REFERENCES `villages` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `customer_addresses`
--

LOCK TABLES `customer_addresses` WRITE;
/*!40000 ALTER TABLE `customer_addresses` DISABLE KEYS */;
/*!40000 ALTER TABLE `customer_addresses` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `customer_balance_mutations`
--

DROP TABLE IF EXISTS `customer_balance_mutations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `customer_balance_mutations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `customer_id` bigint unsigned NOT NULL,
  `type` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `source` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `revision` smallint unsigned NOT NULL DEFAULT '0',
  `amount` decimal(12,2) NOT NULL,
  `payment_id` bigint unsigned DEFAULT NULL,
  `pop_id` bigint unsigned NOT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `note` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `customer_balance_mutations_payment_type_source_revision_unique` (`payment_id`,`type`,`source`,`revision`),
  KEY `customer_balance_mutations_pop_id_foreign` (`pop_id`),
  KEY `customer_balance_mutations_created_by_foreign` (`created_by`),
  KEY `customer_balance_mutations_customer_id_created_at_index` (`customer_id`,`created_at`),
  CONSTRAINT `customer_balance_mutations_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `customer_balance_mutations_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `customer_balance_mutations_payment_id_foreign` FOREIGN KEY (`payment_id`) REFERENCES `payments` (`id`) ON DELETE SET NULL,
  CONSTRAINT `customer_balance_mutations_pop_id_foreign` FOREIGN KEY (`pop_id`) REFERENCES `pops` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `customer_balance_mutations`
--

LOCK TABLES `customer_balance_mutations` WRITE;
/*!40000 ALTER TABLE `customer_balance_mutations` DISABLE KEYS */;
/*!40000 ALTER TABLE `customer_balance_mutations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `customer_billing_waivers`
--

DROP TABLE IF EXISTS `customer_billing_waivers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `customer_billing_waivers` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `customer_id` bigint unsigned NOT NULL,
  `billing_period` varchar(7) COLLATE utf8mb4_unicode_ci NOT NULL,
  `source` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `reason` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `invoice_id` bigint unsigned DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `customer_billing_waivers_customer_id_billing_period_unique` (`customer_id`,`billing_period`),
  KEY `customer_billing_waivers_invoice_id_foreign` (`invoice_id`),
  KEY `customer_billing_waivers_created_by_foreign` (`created_by`),
  CONSTRAINT `customer_billing_waivers_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `customer_billing_waivers_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `customer_billing_waivers_invoice_id_foreign` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `customer_billing_waivers`
--

LOCK TABLES `customer_billing_waivers` WRITE;
/*!40000 ALTER TABLE `customer_billing_waivers` DISABLE KEYS */;
/*!40000 ALTER TABLE `customer_billing_waivers` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `customer_cable_crossing_points`
--

DROP TABLE IF EXISTS `customer_cable_crossing_points`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `customer_cable_crossing_points` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `customer_cable_crossing_id` bigint unsigned NOT NULL,
  `urutan` int unsigned NOT NULL,
  `label` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `latitude` decimal(10,7) NOT NULL,
  `longitude` decimal(10,7) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `cable_crossing_points_urutan_unique` (`customer_cable_crossing_id`,`urutan`),
  CONSTRAINT `crossing_points_crossing_fk` FOREIGN KEY (`customer_cable_crossing_id`) REFERENCES `customer_cable_crossings` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `customer_cable_crossing_points`
--

LOCK TABLES `customer_cable_crossing_points` WRITE;
/*!40000 ALTER TABLE `customer_cable_crossing_points` DISABLE KEYS */;
/*!40000 ALTER TABLE `customer_cable_crossing_points` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `customer_cable_crossings`
--

DROP TABLE IF EXISTS `customer_cable_crossings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `customer_cable_crossings` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `customer_id` bigint unsigned NOT NULL,
  `customer_installation_id` bigint unsigned DEFAULT NULL,
  `inventory_roll_id` bigint unsigned DEFAULT NULL,
  `nama_jalan` varchar(191) COLLATE utf8mb4_unicode_ci NOT NULL,
  `jenis_jalan` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `meter_terpakai` decimal(8,2) DEFAULT NULL,
  `status` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'terpasang',
  `foto_bukti` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `dicatat_oleh` bigint unsigned DEFAULT NULL,
  `dicatat_at` timestamp NULL DEFAULT NULL,
  `deact_task_id` bigint unsigned DEFAULT NULL,
  `diselesaikan_at` timestamp NULL DEFAULT NULL,
  `foto_penarikan` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `alasan_tidak_ditarik` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `customer_cable_crossings_customer_installation_id_foreign` (`customer_installation_id`),
  KEY `customer_cable_crossings_inventory_roll_id_foreign` (`inventory_roll_id`),
  KEY `customer_cable_crossings_dicatat_oleh_foreign` (`dicatat_oleh`),
  KEY `customer_cable_crossings_deact_task_id_foreign` (`deact_task_id`),
  KEY `customer_cable_crossings_customer_id_status_index` (`customer_id`,`status`),
  KEY `customer_cable_crossings_status_index` (`status`),
  CONSTRAINT `customer_cable_crossings_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `customer_cable_crossings_customer_installation_id_foreign` FOREIGN KEY (`customer_installation_id`) REFERENCES `customer_installations` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `customer_cable_crossings_deact_task_id_foreign` FOREIGN KEY (`deact_task_id`) REFERENCES `tasks` (`id`) ON DELETE SET NULL,
  CONSTRAINT `customer_cable_crossings_dicatat_oleh_foreign` FOREIGN KEY (`dicatat_oleh`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `customer_cable_crossings_inventory_roll_id_foreign` FOREIGN KEY (`inventory_roll_id`) REFERENCES `inventory_rolls` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `customer_cable_crossings`
--

LOCK TABLES `customer_cable_crossings` WRITE;
/*!40000 ALTER TABLE `customer_cable_crossings` DISABLE KEYS */;
/*!40000 ALTER TABLE `customer_cable_crossings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `customer_devices`
--

DROP TABLE IF EXISTS `customer_devices`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `customer_devices` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `customer_id` bigint unsigned NOT NULL,
  `device_type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `brand` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `model` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `serial_number` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `mac_address` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `pppoe_username` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `pppoe_password` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `wifi_ssid` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `wifi_password` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `vlan_id` int unsigned DEFAULT NULL,
  `odp` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `odp_port` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `signal_rx_power` decimal(5,2) DEFAULT NULL,
  `connection_mode` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `technical_note` text COLLATE utf8mb4_unicode_ci,
  `device_retrieved_at` timestamp NULL DEFAULT NULL,
  `retrieval_waived_at` timestamp NULL DEFAULT NULL,
  `retrieval_waived_by` bigint unsigned DEFAULT NULL,
  `acquisition_source` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'sewa',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `customer_devices_customer_id_foreign` (`customer_id`),
  KEY `customer_devices_retrieval_waived_by_foreign` (`retrieval_waived_by`),
  CONSTRAINT `customer_devices_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `customer_devices_retrieval_waived_by_foreign` FOREIGN KEY (`retrieval_waived_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `customer_devices`
--

LOCK TABLES `customer_devices` WRITE;
/*!40000 ALTER TABLE `customer_devices` DISABLE KEYS */;
/*!40000 ALTER TABLE `customer_devices` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `customer_documents`
--

DROP TABLE IF EXISTS `customer_documents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `customer_documents` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `customer_id` bigint unsigned NOT NULL,
  `document_type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `file_path` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `uploaded_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `customer_documents_customer_id_foreign` (`customer_id`),
  KEY `customer_documents_uploaded_by_foreign` (`uploaded_by`),
  CONSTRAINT `customer_documents_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `customer_documents_uploaded_by_foreign` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `customer_documents`
--

LOCK TABLES `customer_documents` WRITE;
/*!40000 ALTER TABLE `customer_documents` DISABLE KEYS */;
/*!40000 ALTER TABLE `customer_documents` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `customer_installations`
--

DROP TABLE IF EXISTS `customer_installations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `customer_installations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `customer_id` bigint unsigned NOT NULL,
  `installation_status` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'scheduled',
  `scheduled_date` date DEFAULT NULL,
  `scheduled_time` time DEFAULT NULL,
  `technician_id` bigint unsigned DEFAULT NULL,
  `technician_2_id` bigint unsigned DEFAULT NULL,
  `technician_3_id` bigint unsigned DEFAULT NULL,
  `finished_date` date DEFAULT NULL,
  `installation_photo` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `contract_photo` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `signature_photo` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `installation_note` text COLLATE utf8mb4_unicode_ci,
  `selected_inventory_serial_id` bigint unsigned DEFAULT NULL,
  `selected_inventory_roll_id` bigint unsigned DEFAULT NULL,
  `roll_meters_used` decimal(10,2) DEFAULT NULL,
  `modem_acquisition_choice` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `manual_device_brand` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `manual_device_model` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `manual_device_serial_number` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `modem_sale_price` decimal(15,2) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `start_time` time DEFAULT NULL,
  `end_time` time DEFAULT NULL,
  `technicians` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `assigned_at` timestamp NULL DEFAULT NULL,
  `fop_id` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `started_at` timestamp NULL DEFAULT NULL,
  `completed_at` timestamp NULL DEFAULT NULL,
  `extra_device_shortage` tinyint(1) NOT NULL DEFAULT '0',
  `extra_device_shortage_reason` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `extra_devices_reported_at` timestamp NULL DEFAULT NULL,
  `extra_device_serial_ids` json DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `customer_installations_customer_id_foreign` (`customer_id`),
  KEY `customer_installations_technician_id_foreign` (`technician_id`),
  KEY `customer_installations_technician_2_id_foreign` (`technician_2_id`),
  KEY `customer_installations_technician_3_id_foreign` (`technician_3_id`),
  KEY `customer_installations_selected_inventory_serial_id_foreign` (`selected_inventory_serial_id`),
  KEY `customer_installations_selected_inventory_roll_id_foreign` (`selected_inventory_roll_id`),
  CONSTRAINT `customer_installations_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `customer_installations_selected_inventory_roll_id_foreign` FOREIGN KEY (`selected_inventory_roll_id`) REFERENCES `inventory_rolls` (`id`) ON DELETE SET NULL,
  CONSTRAINT `customer_installations_selected_inventory_serial_id_foreign` FOREIGN KEY (`selected_inventory_serial_id`) REFERENCES `inventory_serials` (`id`) ON DELETE SET NULL,
  CONSTRAINT `customer_installations_technician_2_id_foreign` FOREIGN KEY (`technician_2_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `customer_installations_technician_3_id_foreign` FOREIGN KEY (`technician_3_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `customer_installations_technician_id_foreign` FOREIGN KEY (`technician_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `customer_installations`
--

LOCK TABLES `customer_installations` WRITE;
/*!40000 ALTER TABLE `customer_installations` DISABLE KEYS */;
/*!40000 ALTER TABLE `customer_installations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `customer_package_changes`
--

DROP TABLE IF EXISTS `customer_package_changes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `customer_package_changes` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `customer_id` bigint unsigned NOT NULL,
  `customer_service_id` bigint unsigned NOT NULL,
  `old_internet_package_id` bigint unsigned NOT NULL,
  `new_internet_package_id` bigint unsigned NOT NULL,
  `old_monthly_price` decimal(12,2) NOT NULL,
  `new_monthly_price` decimal(12,2) NOT NULL,
  `billing_period` varchar(7) COLLATE utf8mb4_unicode_ci NOT NULL,
  `effective_date` date NOT NULL,
  `days_in_period` int unsigned NOT NULL,
  `days_old_used` int unsigned NOT NULL,
  `days_new_used` int unsigned NOT NULL,
  `prorate_old_amount` decimal(12,2) NOT NULL,
  `prorate_new_amount` decimal(12,2) NOT NULL,
  `total_recomputed` decimal(12,2) NOT NULL,
  `previously_paid` decimal(12,2) NOT NULL,
  `resulting_invoice_id` bigint unsigned DEFAULT NULL,
  `deposit_mutation_id` bigint unsigned DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `customer_package_changes_customer_id_foreign` (`customer_id`),
  KEY `customer_package_changes_old_internet_package_id_foreign` (`old_internet_package_id`),
  KEY `customer_package_changes_new_internet_package_id_foreign` (`new_internet_package_id`),
  KEY `customer_package_changes_resulting_invoice_id_foreign` (`resulting_invoice_id`),
  KEY `customer_package_changes_deposit_mutation_id_foreign` (`deposit_mutation_id`),
  KEY `customer_package_changes_created_by_foreign` (`created_by`),
  KEY `cpc_service_period_idx` (`customer_service_id`,`billing_period`),
  CONSTRAINT `customer_package_changes_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `customer_package_changes_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `customer_package_changes_customer_service_id_foreign` FOREIGN KEY (`customer_service_id`) REFERENCES `customer_services` (`id`) ON DELETE CASCADE,
  CONSTRAINT `customer_package_changes_deposit_mutation_id_foreign` FOREIGN KEY (`deposit_mutation_id`) REFERENCES `customer_balance_mutations` (`id`) ON DELETE SET NULL,
  CONSTRAINT `customer_package_changes_new_internet_package_id_foreign` FOREIGN KEY (`new_internet_package_id`) REFERENCES `internet_packages` (`id`),
  CONSTRAINT `customer_package_changes_old_internet_package_id_foreign` FOREIGN KEY (`old_internet_package_id`) REFERENCES `internet_packages` (`id`),
  CONSTRAINT `customer_package_changes_resulting_invoice_id_foreign` FOREIGN KEY (`resulting_invoice_id`) REFERENCES `invoices` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `customer_package_changes`
--

LOCK TABLES `customer_package_changes` WRITE;
/*!40000 ALTER TABLE `customer_package_changes` DISABLE KEYS */;
/*!40000 ALTER TABLE `customer_package_changes` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `customer_portal_accounts`
--

DROP TABLE IF EXISTS `customer_portal_accounts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `customer_portal_accounts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `customer_id` bigint unsigned NOT NULL,
  `login_id` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `password_hash` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `password_changed_at` timestamp NULL DEFAULT NULL,
  `failed_attempts` smallint unsigned NOT NULL DEFAULT '0',
  `locked_until` timestamp NULL DEFAULT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending_claim',
  `claimed_at` timestamp NULL DEFAULT NULL,
  `last_login_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `customer_portal_accounts_customer_id_unique` (`customer_id`),
  UNIQUE KEY `customer_portal_accounts_login_id_unique` (`login_id`),
  CONSTRAINT `customer_portal_accounts_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `customer_portal_accounts`
--

LOCK TABLES `customer_portal_accounts` WRITE;
/*!40000 ALTER TABLE `customer_portal_accounts` DISABLE KEYS */;
/*!40000 ALTER TABLE `customer_portal_accounts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `customer_portal_tokens`
--

DROP TABLE IF EXISTS `customer_portal_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `customer_portal_tokens` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `customer_id` bigint unsigned NOT NULL,
  `token_hash` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `parent_id` bigint unsigned DEFAULT NULL,
  `expires_at` timestamp NOT NULL,
  `revoked_at` timestamp NULL DEFAULT NULL,
  `last_used_at` timestamp NULL DEFAULT NULL,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `customer_portal_tokens_parent_id_foreign` (`parent_id`),
  KEY `customer_portal_tokens_customer_id_type_revoked_at_index` (`customer_id`,`type`,`revoked_at`),
  KEY `customer_portal_tokens_lookup_idx` (`type`,`token_hash`,`revoked_at`,`expires_at`),
  KEY `customer_portal_tokens_token_hash_index` (`token_hash`),
  CONSTRAINT `customer_portal_tokens_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `customer_portal_tokens_parent_id_foreign` FOREIGN KEY (`parent_id`) REFERENCES `customer_portal_tokens` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `customer_portal_tokens`
--

LOCK TABLES `customer_portal_tokens` WRITE;
/*!40000 ALTER TABLE `customer_portal_tokens` DISABLE KEYS */;
/*!40000 ALTER TABLE `customer_portal_tokens` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `customer_qr_tokens`
--

DROP TABLE IF EXISTS `customer_qr_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `customer_qr_tokens` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `customer_id` bigint unsigned NOT NULL,
  `token` varchar(26) COLLATE utf8mb4_unicode_ci NOT NULL,
  `signed_pop_id` bigint unsigned NOT NULL,
  `signed_customer_code` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `issued_display_id` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `issued_at` timestamp NOT NULL,
  `issued_by` bigint unsigned DEFAULT NULL,
  `revoked_at` timestamp NULL DEFAULT NULL,
  `revoked_by` bigint unsigned DEFAULT NULL,
  `revoke_reason` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `last_scanned_at` timestamp NULL DEFAULT NULL,
  `scan_count` int unsigned NOT NULL DEFAULT '0',
  `pin_hash` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `pin_issued_at` timestamp NULL DEFAULT NULL,
  `pin_issued_by` bigint unsigned DEFAULT NULL,
  `pin_version` tinyint unsigned NOT NULL DEFAULT '1',
  `pin_must_change` tinyint(1) NOT NULL DEFAULT '1',
  `pin_first_used_at` timestamp NULL DEFAULT NULL,
  `pin_expires_at` timestamp NULL DEFAULT NULL,
  `pin_failed_attempts` tinyint unsigned NOT NULL DEFAULT '0',
  `pin_locked_until` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `customer_qr_tokens_token_unique` (`token`),
  KEY `customer_qr_tokens_signed_pop_id_foreign` (`signed_pop_id`),
  KEY `customer_qr_tokens_issued_by_foreign` (`issued_by`),
  KEY `customer_qr_tokens_revoked_by_foreign` (`revoked_by`),
  KEY `customer_qr_tokens_customer_id_revoked_at_index` (`customer_id`,`revoked_at`),
  KEY `customer_qr_tokens_pin_issued_by_foreign` (`pin_issued_by`),
  CONSTRAINT `customer_qr_tokens_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `customer_qr_tokens_issued_by_foreign` FOREIGN KEY (`issued_by`) REFERENCES `users` (`id`),
  CONSTRAINT `customer_qr_tokens_pin_issued_by_foreign` FOREIGN KEY (`pin_issued_by`) REFERENCES `users` (`id`),
  CONSTRAINT `customer_qr_tokens_revoked_by_foreign` FOREIGN KEY (`revoked_by`) REFERENCES `users` (`id`),
  CONSTRAINT `customer_qr_tokens_signed_pop_id_foreign` FOREIGN KEY (`signed_pop_id`) REFERENCES `pops` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `customer_qr_tokens`
--

LOCK TABLES `customer_qr_tokens` WRITE;
/*!40000 ALTER TABLE `customer_qr_tokens` DISABLE KEYS */;
/*!40000 ALTER TABLE `customer_qr_tokens` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `customer_services`
--

DROP TABLE IF EXISTS `customer_services`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `customer_services` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `customer_id` bigint unsigned NOT NULL,
  `internet_package_id` bigint unsigned DEFAULT NULL,
  `old_request_id` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `old_cost_id` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `request_status` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `installation_status` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `network_type` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `member_type` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reason` text COLLATE utf8mb4_unicode_ci,
  `package_name_snapshot` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `download_speed_snapshot` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `upload_speed_snapshot` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `monthly_price` decimal(12,2) NOT NULL,
  `discount` decimal(12,2) NOT NULL DEFAULT '0.00',
  `ppn` decimal(12,2) NOT NULL DEFAULT '0.00',
  `other_fee` decimal(12,2) DEFAULT NULL,
  `total_monthly_bill` decimal(12,2) NOT NULL,
  `activation_date` date DEFAULT NULL,
  `due_date` date DEFAULT NULL,
  `billing_cycle` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'monthly',
  `service_status` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'calon_pelanggan',
  `billing_status` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `profile` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `contract_type` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `activation_time` time DEFAULT NULL,
  `activated_by_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `admin_filter_at` datetime DEFAULT NULL,
  `admin_filter_by_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `activated_by_user_id` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `customer_services_internet_package_id_foreign` (`internet_package_id`),
  KEY `customer_services_activated_by_user_id_foreign` (`activated_by_user_id`),
  KEY `customer_services_old_request_id_idx` (`old_request_id`),
  KEY `customer_services_old_cost_id_idx` (`old_cost_id`),
  KEY `customer_services_customer_status_idx` (`customer_id`,`service_status`),
  CONSTRAINT `customer_services_activated_by_user_id_foreign` FOREIGN KEY (`activated_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `customer_services_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `customer_services_internet_package_id_foreign` FOREIGN KEY (`internet_package_id`) REFERENCES `internet_packages` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `customer_services`
--

LOCK TABLES `customer_services` WRITE;
/*!40000 ALTER TABLE `customer_services` DISABLE KEYS */;
/*!40000 ALTER TABLE `customer_services` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `customer_status_logs`
--

DROP TABLE IF EXISTS `customer_status_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `customer_status_logs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `customer_id` bigint unsigned NOT NULL,
  `from_status` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `to_status` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `changed_by` bigint unsigned DEFAULT NULL,
  `note` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `customer_status_logs_changed_by_foreign` (`changed_by`),
  KEY `customer_status_logs_customer_created_idx` (`customer_id`,`created_at`),
  CONSTRAINT `customer_status_logs_changed_by_foreign` FOREIGN KEY (`changed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `customer_status_logs_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `customer_status_logs`
--

LOCK TABLES `customer_status_logs` WRITE;
/*!40000 ALTER TABLE `customer_status_logs` DISABLE KEYS */;
/*!40000 ALTER TABLE `customer_status_logs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `customer_surveys`
--

DROP TABLE IF EXISTS `customer_surveys`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `customer_surveys` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `customer_id` bigint unsigned NOT NULL,
  `survey_status` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `survey_date` date DEFAULT NULL,
  `start_time` time DEFAULT NULL,
  `end_time` time DEFAULT NULL,
  `technician_id` bigint unsigned DEFAULT NULL,
  `surveyor_2_id` bigint unsigned DEFAULT NULL,
  `surveyor_3_id` bigint unsigned DEFAULT NULL,
  `required_tools` text COLLATE utf8mb4_unicode_ci,
  `cable_estimation_meter` int DEFAULT NULL,
  `nearest_odp` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `requested_installation_date` date DEFAULT NULL,
  `survey_photo` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `house_photo` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `survey_note` text COLLATE utf8mb4_unicode_ci,
  `difficulty_level` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `end_date` date DEFAULT NULL,
  `duration_minutes` int DEFAULT NULL,
  `surveyors` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `assigned_at` timestamp NULL DEFAULT NULL,
  `fop_id` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `started_at` timestamp NULL DEFAULT NULL,
  `completed_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `customer_surveys_customer_id_foreign` (`customer_id`),
  KEY `customer_surveys_technician_id_foreign` (`technician_id`),
  KEY `customer_surveys_surveyor_2_id_foreign` (`surveyor_2_id`),
  KEY `customer_surveys_surveyor_3_id_foreign` (`surveyor_3_id`),
  CONSTRAINT `customer_surveys_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `customer_surveys_surveyor_2_id_foreign` FOREIGN KEY (`surveyor_2_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `customer_surveys_surveyor_3_id_foreign` FOREIGN KEY (`surveyor_3_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `customer_surveys_technician_id_foreign` FOREIGN KEY (`technician_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `customer_surveys`
--

LOCK TABLES `customer_surveys` WRITE;
/*!40000 ALTER TABLE `customer_surveys` DISABLE KEYS */;
/*!40000 ALTER TABLE `customer_surveys` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `customer_technical_details`
--

DROP TABLE IF EXISTS `customer_technical_details`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `customer_technical_details` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `customer_id` bigint unsigned NOT NULL,
  `old_report_id` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `old_customer_id` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `old_request_id` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `connection_type` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `test_upload` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `test_download` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ssid` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `antenna_mac` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `router_mac` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `router_or_ont_serial` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `odp_number` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `odp_port` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `olt_port` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `olt_number` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `olt_slot` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `vlan` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `wireless_signal` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `fiber_signal` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `location_source` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `note` text COLLATE utf8mb4_unicode_ci,
  `speedtest_photo` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `form_photo` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `signed_form_photo` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `router_photo` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cable_photo` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `passive_device` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `passive_device_type` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `passive_device_qty` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `passive_device_note` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `branch_number` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `pop_number` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `router_number` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `initial_attenuation` decimal(5,2) DEFAULT NULL,
  `actual_attenuation` decimal(5,2) DEFAULT NULL,
  `test_date` date DEFAULT NULL,
  `test_time` time DEFAULT NULL,
  `jitter_ms` decimal(8,2) DEFAULT NULL,
  `latency_ms` decimal(8,2) DEFAULT NULL,
  `packet_loss_percent` decimal(5,2) DEFAULT NULL,
  `speed_conformity_percent` decimal(5,2) DEFAULT NULL,
  `quality_score` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `customer_technical_details_old_report_id_unique` (`old_report_id`),
  KEY `customer_technical_details_customer_id_foreign` (`customer_id`),
  KEY `customer_technical_details_old_customer_id_index` (`old_customer_id`),
  KEY `customer_technical_details_old_request_id_index` (`old_request_id`),
  CONSTRAINT `customer_technical_details_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `customer_technical_details`
--

LOCK TABLES `customer_technical_details` WRITE;
/*!40000 ALTER TABLE `customer_technical_details` DISABLE KEYS */;
/*!40000 ALTER TABLE `customer_technical_details` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `customer_termination_reasons`
--

DROP TABLE IF EXISTS `customer_termination_reasons`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `customer_termination_reasons` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `default_penalty_amount` decimal(12,2) NOT NULL DEFAULT '0.00',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `customer_termination_reasons_name_unique` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `customer_termination_reasons`
--

LOCK TABLES `customer_termination_reasons` WRITE;
/*!40000 ALTER TABLE `customer_termination_reasons` DISABLE KEYS */;
/*!40000 ALTER TABLE `customer_termination_reasons` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `customers`
--

DROP TABLE IF EXISTS `customers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `customers` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `person_id` bigint unsigned DEFAULT NULL,
  `customer_code` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `old_customer_id` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `old_request_id` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cid` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `full_name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `identity_number` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `gender` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_type` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `company_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `npwp` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `primary_phone` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `alternative_phone` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `registration_date` datetime NOT NULL,
  `registered_by_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `data_completeness_status` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `pop_id` bigint unsigned DEFAULT NULL,
  `collector_id` bigint unsigned DEFAULT NULL,
  `distribution_id` bigint unsigned DEFAULT NULL,
  `mini_pop_id` bigint unsigned DEFAULT NULL,
  `status` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'registered',
  `pending_initial_invoice` json DEFAULT NULL,
  `rejected_at` timestamp NULL DEFAULT NULL,
  `terminated_at` timestamp NULL DEFAULT NULL,
  `termination_reason_id` bigint unsigned DEFAULT NULL,
  `termination_note` text COLLATE utf8mb4_unicode_ci,
  `address` text COLLATE utf8mb4_unicode_ci,
  `latitude` decimal(10,7) DEFAULT NULL,
  `longitude` decimal(10,7) DEFAULT NULL,
  `foto_rumah` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `city_id` bigint unsigned DEFAULT NULL,
  `district_id` bigint unsigned DEFAULT NULL,
  `village_id` bigint unsigned DEFAULT NULL,
  `internet_package_id` bigint unsigned DEFAULT NULL,
  `contract_period_months` int NOT NULL DEFAULT '12',
  `discount_amount` decimal(15,2) NOT NULL DEFAULT '0.00',
  `tax_percent` decimal(5,2) NOT NULL DEFAULT '11.00',
  `sales_code` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `agent_code` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `referral_customer_code` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sales_user_id` bigint unsigned DEFAULT NULL,
  `agent_id` bigint unsigned DEFAULT NULL,
  `referral_customer_id` bigint unsigned DEFAULT NULL,
  `foto_kontrak` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ont_sn` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `odp_code` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `olt_code` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `vlan_id` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `customers_pop_id_customer_code_unique` (`pop_id`,`customer_code`),
  KEY `customers_city_id_foreign` (`city_id`),
  KEY `customers_district_id_foreign` (`district_id`),
  KEY `customers_village_id_foreign` (`village_id`),
  KEY `customers_internet_package_id_foreign` (`internet_package_id`),
  KEY `customers_created_by_foreign` (`created_by`),
  KEY `customers_updated_by_foreign` (`updated_by`),
  KEY `customers_distribution_id_foreign` (`distribution_id`),
  KEY `customers_mini_pop_id_foreign` (`mini_pop_id`),
  KEY `customers_old_customer_id_idx` (`old_customer_id`),
  KEY `customers_old_request_id_idx` (`old_request_id`),
  KEY `customers_pop_status_idx` (`pop_id`,`status`),
  KEY `customers_pop_completeness_idx` (`pop_id`,`data_completeness_status`),
  KEY `customers_status_created_idx` (`status`,`created_at`),
  KEY `customers_pop_registration_idx` (`pop_id`,`registration_date`),
  KEY `customers_person_id_foreign` (`person_id`),
  KEY `customers_status_rejected_idx` (`status`,`rejected_at`),
  KEY `customers_status_terminated_idx` (`status`,`terminated_at`),
  KEY `customers_customer_code_idx` (`customer_code`),
  KEY `customers_cid_idx` (`cid`),
  KEY `customers_primary_phone_idx` (`primary_phone`),
  KEY `customers_identity_number_idx` (`identity_number`),
  KEY `customers_sales_user_id_foreign` (`sales_user_id`),
  KEY `customers_agent_id_foreign` (`agent_id`),
  KEY `customers_referral_customer_id_foreign` (`referral_customer_id`),
  KEY `customers_termination_reason_id_foreign` (`termination_reason_id`),
  KEY `customers_updated_at_idx` (`updated_at`),
  KEY `customers_worksheet_unassigned_idx` (`collector_id`,`full_name`),
  CONSTRAINT `customers_agent_id_foreign` FOREIGN KEY (`agent_id`) REFERENCES `agents` (`id`) ON DELETE SET NULL,
  CONSTRAINT `customers_city_id_foreign` FOREIGN KEY (`city_id`) REFERENCES `cities` (`id`) ON DELETE SET NULL,
  CONSTRAINT `customers_collector_id_foreign` FOREIGN KEY (`collector_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `customers_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `customers_distribution_id_foreign` FOREIGN KEY (`distribution_id`) REFERENCES `distributions` (`id`) ON DELETE SET NULL,
  CONSTRAINT `customers_district_id_foreign` FOREIGN KEY (`district_id`) REFERENCES `districts` (`id`) ON DELETE SET NULL,
  CONSTRAINT `customers_internet_package_id_foreign` FOREIGN KEY (`internet_package_id`) REFERENCES `internet_packages` (`id`) ON DELETE SET NULL,
  CONSTRAINT `customers_mini_pop_id_foreign` FOREIGN KEY (`mini_pop_id`) REFERENCES `pops` (`id`) ON DELETE SET NULL,
  CONSTRAINT `customers_person_id_foreign` FOREIGN KEY (`person_id`) REFERENCES `persons` (`id`) ON DELETE SET NULL,
  CONSTRAINT `customers_pop_id_foreign` FOREIGN KEY (`pop_id`) REFERENCES `pops` (`id`) ON DELETE SET NULL,
  CONSTRAINT `customers_referral_customer_id_foreign` FOREIGN KEY (`referral_customer_id`) REFERENCES `customers` (`id`) ON DELETE SET NULL,
  CONSTRAINT `customers_sales_user_id_foreign` FOREIGN KEY (`sales_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `customers_termination_reason_id_foreign` FOREIGN KEY (`termination_reason_id`) REFERENCES `customer_termination_reasons` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `customers_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `customers_village_id_foreign` FOREIGN KEY (`village_id`) REFERENCES `villages` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `customers`
--

LOCK TABLES `customers` WRITE;
/*!40000 ALTER TABLE `customers` DISABLE KEYS */;
/*!40000 ALTER TABLE `customers` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `device_retrieval_comments`
--

DROP TABLE IF EXISTS `device_retrieval_comments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `device_retrieval_comments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `task_device_retrieval_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `body` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `device_retrieval_comments_task_device_retrieval_id_foreign` (`task_device_retrieval_id`),
  KEY `device_retrieval_comments_user_id_foreign` (`user_id`),
  CONSTRAINT `device_retrieval_comments_task_device_retrieval_id_foreign` FOREIGN KEY (`task_device_retrieval_id`) REFERENCES `task_device_retrievals` (`id`) ON DELETE CASCADE,
  CONSTRAINT `device_retrieval_comments_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `device_retrieval_comments`
--

LOCK TABLES `device_retrieval_comments` WRITE;
/*!40000 ALTER TABLE `device_retrieval_comments` DISABLE KEYS */;
/*!40000 ALTER TABLE `device_retrieval_comments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `device_retrieval_logs`
--

DROP TABLE IF EXISTS `device_retrieval_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `device_retrieval_logs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `customer_id` bigint unsigned NOT NULL,
  `serial_id` bigint unsigned NOT NULL,
  `serial_number` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `item_id` bigint unsigned DEFAULT NULL,
  `source` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `task_id` bigint unsigned DEFAULT NULL,
  `retrieved_by` bigint unsigned DEFAULT NULL,
  `received_by` bigint unsigned DEFAULT NULL,
  `warehouse_pop_id` bigint unsigned DEFAULT NULL,
  `condition` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `estimated_value` decimal(15,2) DEFAULT NULL,
  `condition_photo` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `accessories` json DEFAULT NULL,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `retrieved_at` timestamp NOT NULL,
  `received_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `device_retrieval_logs_serial_id_foreign` (`serial_id`),
  KEY `device_retrieval_logs_item_id_foreign` (`item_id`),
  KEY `device_retrieval_logs_task_id_foreign` (`task_id`),
  KEY `device_retrieval_logs_received_by_foreign` (`received_by`),
  KEY `device_retrieval_logs_customer_id_retrieved_at_index` (`customer_id`,`retrieved_at`),
  KEY `device_retrieval_logs_retrieved_by_retrieved_at_index` (`retrieved_by`,`retrieved_at`),
  KEY `device_retrieval_logs_warehouse_pop_id_retrieved_at_index` (`warehouse_pop_id`,`retrieved_at`),
  CONSTRAINT `device_retrieval_logs_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`),
  CONSTRAINT `device_retrieval_logs_item_id_foreign` FOREIGN KEY (`item_id`) REFERENCES `items` (`id`) ON DELETE SET NULL,
  CONSTRAINT `device_retrieval_logs_received_by_foreign` FOREIGN KEY (`received_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `device_retrieval_logs_retrieved_by_foreign` FOREIGN KEY (`retrieved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `device_retrieval_logs_serial_id_foreign` FOREIGN KEY (`serial_id`) REFERENCES `inventory_serials` (`id`),
  CONSTRAINT `device_retrieval_logs_task_id_foreign` FOREIGN KEY (`task_id`) REFERENCES `tasks` (`id`) ON DELETE SET NULL,
  CONSTRAINT `device_retrieval_logs_warehouse_pop_id_foreign` FOREIGN KEY (`warehouse_pop_id`) REFERENCES `pops` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `device_retrieval_logs`
--

LOCK TABLES `device_retrieval_logs` WRITE;
/*!40000 ALTER TABLE `device_retrieval_logs` DISABLE KEYS */;
/*!40000 ALTER TABLE `device_retrieval_logs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `distributions`
--

DROP TABLE IF EXISTS `distributions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `distributions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `pop_id` bigint unsigned NOT NULL,
  `code` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `distributions_pop_id_code_unique` (`pop_id`,`code`),
  UNIQUE KEY `distributions_code_unique` (`code`),
  CONSTRAINT `distributions_pop_id_foreign` FOREIGN KEY (`pop_id`) REFERENCES `pops` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `distributions`
--

LOCK TABLES `distributions` WRITE;
/*!40000 ALTER TABLE `distributions` DISABLE KEYS */;
/*!40000 ALTER TABLE `distributions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `districts`
--

DROP TABLE IF EXISTS `districts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `districts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `city_id` bigint unsigned NOT NULL,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `districts_city_id_name_unique` (`city_id`,`name`),
  CONSTRAINT `districts_city_id_foreign` FOREIGN KEY (`city_id`) REFERENCES `cities` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `districts`
--

LOCK TABLES `districts` WRITE;
/*!40000 ALTER TABLE `districts` DISABLE KEYS */;
/*!40000 ALTER TABLE `districts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `failed_jobs`
--

DROP TABLE IF EXISTS `failed_jobs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `failed_jobs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `uuid` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `connection` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `queue` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `payload` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `exception` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `failed_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `failed_jobs_uuid_unique` (`uuid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `failed_jobs`
--

LOCK TABLES `failed_jobs` WRITE;
/*!40000 ALTER TABLE `failed_jobs` DISABLE KEYS */;
/*!40000 ALTER TABLE `failed_jobs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `features`
--

DROP TABLE IF EXISTS `features`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `features` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `parent_id` bigint unsigned DEFAULT NULL,
  `code` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'root',
  `sort_order` int NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `features_code_unique` (`code`),
  KEY `features_parent_id_index` (`parent_id`),
  KEY `features_type_index` (`type`),
  CONSTRAINT `features_parent_id_foreign` FOREIGN KEY (`parent_id`) REFERENCES `features` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=38 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `features`
--

LOCK TABLES `features` WRITE;
/*!40000 ALTER TABLE `features` DISABLE KEYS */;
INSERT INTO `features` VALUES (1,NULL,'manuals','Pusat Panduan','root',30,1,'2026-11-26 15:49:02','2026-11-26 15:49:02'),(2,NULL,'dashboard','Dashboard','root',1,1,'2026-11-26 15:49:02','2026-11-26 15:49:02'),(3,NULL,'master_wilayah','Master Data Wilayah','root',2,1,'2026-11-26 15:49:02','2026-11-26 15:49:02'),(4,NULL,'pops','POP/Cabang','root',3,1,'2026-11-26 15:49:02','2026-11-26 15:49:02'),(5,NULL,'master_distribusi','Master Distribusi','root',4,1,'2026-11-26 15:49:02','2026-11-26 15:49:02'),(6,NULL,'packages','Paket Internet','root',5,1,'2026-11-26 15:49:02','2026-11-26 15:49:02'),(7,NULL,'master_status_pelanggan','Master Status Pelanggan','root',6,1,'2026-11-26 15:49:02','2026-11-26 15:49:02'),(8,NULL,'users','User Management','root',8,1,'2026-11-26 15:49:02','2026-11-26 15:49:02'),(9,NULL,'roles','Role & Permission','root',9,1,'2026-11-26 15:49:02','2026-11-26 15:49:02'),(10,NULL,'customers','Pelanggan','root',10,1,'2026-11-26 15:49:02','2026-11-26 15:49:02'),(11,NULL,'invoices','Tagihan','root',11,1,'2026-11-26 15:49:02','2026-11-26 15:49:02'),(12,NULL,'payments','Pembayaran','root',12,1,'2026-11-26 15:49:02','2026-11-26 15:49:02'),(13,NULL,'kolektor','Worklist Kolektor','root',12,1,'2026-11-26 15:49:02','2026-11-26 15:49:02'),(14,NULL,'collector_worksheet','Worksheet Admin (Kolektor)','root',12,1,'2026-11-26 15:49:02','2026-11-26 15:49:02'),(15,NULL,'cash_deposit','Setoran Kas (Admin → Owner/Bank)','root',12,1,'2026-11-26 15:49:02','2026-11-26 15:49:02'),(16,NULL,'reports','Laporan','root',13,1,'2026-11-26 15:49:02','2026-11-26 15:49:02'),(17,NULL,'collector_report','Laporan Bulanan Admin','root',13,1,'2026-11-26 15:49:02','2026-11-26 15:49:02'),(18,NULL,'modem_sale_reconciliation','Rekonsiliasi Modem Terjual','root',13,1,'2026-11-26 15:49:02','2026-11-26 15:49:02'),(19,NULL,'collector_payment_report','Laporan Bayar Kolektor','root',13,1,'2026-11-26 15:49:02','2026-11-26 15:49:02'),(20,NULL,'audit_logs','Audit Log','root',14,1,'2026-11-26 15:49:02','2026-11-26 15:49:02'),(21,NULL,'fop_tasks','Tiket FOP — Perencanaan & Kategori','root',15,1,'2026-11-26 15:49:02','2026-11-26 15:49:02'),(22,NULL,'customers.detail.survey','Survey Pelanggan','root',17,1,'2026-11-26 15:49:02','2026-11-26 15:49:02'),(23,NULL,'customers.detail.installation','Pemasangan Pelanggan','root',18,1,'2026-11-26 15:49:02','2026-11-26 15:49:02'),(24,10,'customers.import','Import Pelanggan','sub_feature',1,1,'2026-11-26 15:49:02','2026-11-26 15:49:02'),(25,10,'customers.detail','Detail Pelanggan','sub_feature',2,1,'2026-11-26 15:49:02','2026-11-26 15:49:02'),(26,10,'customers.terminated','List Pelanggan Putus','sub_feature',3,1,'2026-11-26 15:49:02','2026-11-26 15:49:02'),(27,10,'customers.failed','List Pelanggan Gagal','sub_feature',4,1,'2026-11-26 15:49:02','2026-11-26 15:49:02'),(28,10,'customers.isolir_queue','List Pelanggan Isolir','sub_feature',6,1,'2026-11-26 15:49:02','2026-11-26 15:49:02'),(29,10,'customers.registration','Registrasi — Skip Survey & Bypass','sub_feature',5,1,'2026-11-26 15:49:02','2026-11-26 15:49:02'),(30,25,'customers.detail.identity','Identitas Pelanggan','mini_feature',1,1,'2026-11-26 15:49:02','2026-11-26 15:49:02'),(31,25,'customers.detail.address','Alamat Pelanggan','mini_feature',2,1,'2026-11-26 15:49:02','2026-11-26 15:49:02'),(32,25,'customers.detail.packages','Paket & Layanan','mini_feature',3,1,'2026-11-26 15:49:02','2026-11-26 15:49:02'),(33,25,'customers.detail.devices','Perangkat Pelanggan','mini_feature',4,1,'2026-11-26 15:49:02','2026-11-26 15:49:02'),(34,25,'customers.detail.documents','Dokumen Pelanggan','mini_feature',5,1,'2026-11-26 15:49:02','2026-11-26 15:49:02'),(35,NULL,'tasks','Eksekusi Task — Penjadwalan, Checklist & Quality Gate','root',16,1,'2026-11-26 15:49:02','2026-11-26 15:49:02'),(36,35,'tasks.fop','Aksi FOP (Koordinator Lapangan)','sub_feature',1,1,'2026-11-26 15:49:03','2026-11-26 15:49:03'),(37,35,'tasks.teknisi','Aksi Teknisi (Eksekutor Lapangan)','sub_feature',2,1,'2026-11-26 15:49:03','2026-11-26 15:49:03');
/*!40000 ALTER TABLE `features` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `fop_task_status_history`
--

DROP TABLE IF EXISTS `fop_task_status_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `fop_task_status_history` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `fop_task_id` bigint unsigned NOT NULL,
  `from_status` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `to_status` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `changed_by` bigint unsigned DEFAULT NULL,
  `changed_at` timestamp NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fop_task_status_history_changed_by_foreign` (`changed_by`),
  KEY `fop_task_status_history_fop_task_id_index` (`fop_task_id`),
  CONSTRAINT `fop_task_status_history_changed_by_foreign` FOREIGN KEY (`changed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fop_task_status_history_fop_task_id_foreign` FOREIGN KEY (`fop_task_id`) REFERENCES `fop_tasks` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `fop_task_status_history`
--

LOCK TABLES `fop_task_status_history` WRITE;
/*!40000 ALTER TABLE `fop_task_status_history` DISABLE KEYS */;
/*!40000 ALTER TABLE `fop_task_status_history` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `fop_task_team_user`
--

DROP TABLE IF EXISTS `fop_task_team_user`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `fop_task_team_user` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `fop_task_team_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `fop_task_team_user_fop_task_team_id_user_id_unique` (`fop_task_team_id`,`user_id`),
  KEY `fop_task_team_user_user_id_foreign` (`user_id`),
  CONSTRAINT `fop_task_team_user_fop_task_team_id_foreign` FOREIGN KEY (`fop_task_team_id`) REFERENCES `fop_task_teams` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fop_task_team_user_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `fop_task_team_user`
--

LOCK TABLES `fop_task_team_user` WRITE;
/*!40000 ALTER TABLE `fop_task_team_user` DISABLE KEYS */;
/*!40000 ALTER TABLE `fop_task_team_user` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `fop_task_teams`
--

DROP TABLE IF EXISTS `fop_task_teams`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `fop_task_teams` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Nama tim, e.g. Tim 1',
  `work_date` date NOT NULL COMMENT 'Tanggal berlaku tim (1 hari, bisa lanjut kalau ada task pending)',
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fop_task_teams_created_by_foreign` (`created_by`),
  KEY `fop_task_teams_work_date_index` (`work_date`),
  CONSTRAINT `fop_task_teams_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `fop_task_teams`
--

LOCK TABLES `fop_task_teams` WRITE;
/*!40000 ALTER TABLE `fop_task_teams` DISABLE KEYS */;
/*!40000 ALTER TABLE `fop_task_teams` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `fop_task_user`
--

DROP TABLE IF EXISTS `fop_task_user`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `fop_task_user` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `fop_task_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `fop_task_user_fop_task_id_user_id_unique` (`fop_task_id`,`user_id`),
  KEY `fop_task_user_user_id_index` (`user_id`),
  CONSTRAINT `fop_task_user_fop_task_id_foreign` FOREIGN KEY (`fop_task_id`) REFERENCES `fop_tasks` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fop_task_user_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `fop_task_user`
--

LOCK TABLES `fop_task_user` WRITE;
/*!40000 ALTER TABLE `fop_task_user` DISABLE KEYS */;
/*!40000 ALTER TABLE `fop_task_user` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `fop_tasks`
--

DROP TABLE IF EXISTS `fop_tasks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `fop_tasks` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `task_id` bigint unsigned DEFAULT NULL,
  `team_id` bigint unsigned DEFAULT NULL,
  `manual_override_at` timestamp NULL DEFAULT NULL COMMENT 'Kalau terisi, hasil drop-in manual (C2/C3) ke Team ini gak boleh ketimpa rebuild otomatis.',
  `task_number` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Nomor task FOP unik, e.g. TFOP-2026-0001',
  `category` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'SURVEY|PSB|MTN|DEAC|RELOKASI|C-REQ|O-REQ|INFR REQ',
  `task_date` datetime DEFAULT NULL COMMENT 'Tanggal & Waktu Task',
  `tugas` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Deskripsi tugas dinamis',
  `village_id` bigint unsigned DEFAULT NULL,
  `pop_id` bigint unsigned DEFAULT NULL,
  `scope_pop_id` bigint unsigned DEFAULT NULL,
  `scope_network_node_id` bigint unsigned DEFAULT NULL,
  `scope_infrastructure_slot_id` bigint unsigned DEFAULT NULL,
  `scope_infrastructure_port_id` bigint unsigned DEFAULT NULL,
  `scope_snapshot` json DEFAULT NULL,
  `customer_id` bigint unsigned DEFAULT NULL,
  `issue` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `notes` text COLLATE utf8mb4_unicode_ci COMMENT 'Catatan',
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft' COMMENT 'draft|terjadwal|in_progress|pending|selesai|dibatalkan',
  `priority` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'low' COMMENT 'low|Medium|High|Urgent',
  `handling_sla_hours` int unsigned DEFAULT NULL,
  `sla_breach_notified_at` timestamp NULL DEFAULT NULL,
  `pending_reason` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Alasan pending dari teknisi/client',
  `client_request_date` date DEFAULT NULL COMMENT 'Tanggal request dari client jika pending',
  `cancelled_at` timestamp NULL DEFAULT NULL COMMENT 'Waktu pembatalan',
  `cancel_reason` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `fop_tasks_task_number_unique` (`task_number`),
  UNIQUE KEY `fop_tasks_task_id_unique` (`task_id`),
  KEY `fop_tasks_village_id_foreign` (`village_id`),
  KEY `fop_tasks_status_index` (`status`),
  KEY `fop_tasks_priority_index` (`priority`),
  KEY `fop_tasks_category_index` (`category`),
  KEY `fop_tasks_team_id_foreign` (`team_id`),
  KEY `fop_tasks_task_date_index` (`task_date`),
  KEY `fop_tasks_pop_date_status_idx` (`pop_id`,`task_date`,`status`),
  KEY `fop_tasks_customer_cat_status_idx` (`customer_id`,`category`,`status`),
  KEY `fop_tasks_scope_pop_id_foreign` (`scope_pop_id`),
  KEY `fop_tasks_scope_network_node_id_foreign` (`scope_network_node_id`),
  KEY `fop_tasks_scope_infrastructure_slot_id_foreign` (`scope_infrastructure_slot_id`),
  KEY `fop_tasks_scope_infrastructure_port_id_foreign` (`scope_infrastructure_port_id`),
  CONSTRAINT `fop_tasks_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fop_tasks_pop_id_foreign` FOREIGN KEY (`pop_id`) REFERENCES `pops` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fop_tasks_scope_infrastructure_port_id_foreign` FOREIGN KEY (`scope_infrastructure_port_id`) REFERENCES `network_nodes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fop_tasks_scope_infrastructure_slot_id_foreign` FOREIGN KEY (`scope_infrastructure_slot_id`) REFERENCES `network_nodes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fop_tasks_scope_network_node_id_foreign` FOREIGN KEY (`scope_network_node_id`) REFERENCES `network_nodes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fop_tasks_scope_pop_id_foreign` FOREIGN KEY (`scope_pop_id`) REFERENCES `pops` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fop_tasks_task_id_foreign` FOREIGN KEY (`task_id`) REFERENCES `tasks` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fop_tasks_team_id_foreign` FOREIGN KEY (`team_id`) REFERENCES `fop_task_teams` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fop_tasks_village_id_foreign` FOREIGN KEY (`village_id`) REFERENCES `villages` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `fop_tasks`
--

LOCK TABLES `fop_tasks` WRITE;
/*!40000 ALTER TABLE `fop_tasks` DISABLE KEYS */;
/*!40000 ALTER TABLE `fop_tasks` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `import_batches`
--

DROP TABLE IF EXISTS `import_batches`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `import_batches` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `batch_number` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `file_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `uploaded_by` bigint unsigned NOT NULL,
  `total_rows` int NOT NULL DEFAULT '0',
  `valid_rows` int NOT NULL DEFAULT '0',
  `invalid_rows` int NOT NULL DEFAULT '0',
  `imported_rows` int NOT NULL DEFAULT '0',
  `status` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `import_batches_batch_number_unique` (`batch_number`),
  KEY `import_batches_uploaded_by_foreign` (`uploaded_by`),
  CONSTRAINT `import_batches_uploaded_by_foreign` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `import_batches`
--

LOCK TABLES `import_batches` WRITE;
/*!40000 ALTER TABLE `import_batches` DISABLE KEYS */;
/*!40000 ALTER TABLE `import_batches` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `import_errors`
--

DROP TABLE IF EXISTS `import_errors`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `import_errors` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `import_batch_id` bigint unsigned NOT NULL,
  `row_number` int DEFAULT NULL,
  `field_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `error_message` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `raw_data` json DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `import_errors_import_batch_id_foreign` (`import_batch_id`),
  CONSTRAINT `import_errors_import_batch_id_foreign` FOREIGN KEY (`import_batch_id`) REFERENCES `import_batches` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `import_errors`
--

LOCK TABLES `import_errors` WRITE;
/*!40000 ALTER TABLE `import_errors` DISABLE KEYS */;
/*!40000 ALTER TABLE `import_errors` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `infrastructure_balances`
--

DROP TABLE IF EXISTS `infrastructure_balances`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `infrastructure_balances` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `item_id` bigint unsigned NOT NULL,
  `lot_no` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `network_node_id` bigint unsigned DEFAULT NULL,
  `pop_id` bigint unsigned DEFAULT NULL,
  `infrastructure_slot_id` bigint unsigned DEFAULT NULL,
  `infrastructure_port_id` bigint unsigned DEFAULT NULL,
  `location_key` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `qty` decimal(12,2) NOT NULL DEFAULT '0.00',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `infrastructure_balances_network_node_id_foreign` (`network_node_id`),
  KEY `infrastructure_balances_item_id_network_node_id_index` (`item_id`,`network_node_id`),
  KEY `infrastructure_balances_pop_id_foreign` (`pop_id`),
  KEY `infrastructure_balances_infrastructure_slot_id_foreign` (`infrastructure_slot_id`),
  KEY `infrastructure_balances_infrastructure_port_id_foreign` (`infrastructure_port_id`),
  CONSTRAINT `infrastructure_balances_infrastructure_port_id_foreign` FOREIGN KEY (`infrastructure_port_id`) REFERENCES `network_nodes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `infrastructure_balances_infrastructure_slot_id_foreign` FOREIGN KEY (`infrastructure_slot_id`) REFERENCES `network_nodes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `infrastructure_balances_item_id_foreign` FOREIGN KEY (`item_id`) REFERENCES `items` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `infrastructure_balances_network_node_id_foreign` FOREIGN KEY (`network_node_id`) REFERENCES `network_nodes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `infrastructure_balances_pop_id_foreign` FOREIGN KEY (`pop_id`) REFERENCES `pops` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `infrastructure_balances`
--

LOCK TABLES `infrastructure_balances` WRITE;
/*!40000 ALTER TABLE `infrastructure_balances` DISABLE KEYS */;
/*!40000 ALTER TABLE `infrastructure_balances` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `infrastructure_connections`
--

DROP TABLE IF EXISTS `infrastructure_connections`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `infrastructure_connections` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `source_infrastructure_port_id` bigint unsigned NOT NULL,
  `target_network_node_id` bigint unsigned DEFAULT NULL,
  `target_infrastructure_port_id` bigint unsigned DEFAULT NULL,
  `target_label` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `verification_status` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'belum_terverifikasi',
  `active_key` tinyint unsigned DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `verified_by` bigint unsigned DEFAULT NULL,
  `verified_at` timestamp NULL DEFAULT NULL,
  `released_by` bigint unsigned DEFAULT NULL,
  `released_at` timestamp NULL DEFAULT NULL,
  `release_note` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `infra_conn_target_node_active_unique` (`target_network_node_id`,`active_key`),
  UNIQUE KEY `infra_conn_target_port_active_unique` (`target_infrastructure_port_id`,`active_key`),
  KEY `infrastructure_connections_created_by_foreign` (`created_by`),
  KEY `infrastructure_connections_verified_by_foreign` (`verified_by`),
  KEY `infrastructure_connections_released_by_foreign` (`released_by`),
  KEY `infra_conn_source_active_idx` (`source_infrastructure_port_id`,`active_key`),
  CONSTRAINT `infrastructure_connections_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `infrastructure_connections_released_by_foreign` FOREIGN KEY (`released_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `infrastructure_connections_source_infrastructure_port_id_foreign` FOREIGN KEY (`source_infrastructure_port_id`) REFERENCES `network_nodes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `infrastructure_connections_target_infrastructure_port_id_foreign` FOREIGN KEY (`target_infrastructure_port_id`) REFERENCES `network_nodes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `infrastructure_connections_target_network_node_id_foreign` FOREIGN KEY (`target_network_node_id`) REFERENCES `network_nodes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `infrastructure_connections_verified_by_foreign` FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `infrastructure_connections`
--

LOCK TABLES `infrastructure_connections` WRITE;
/*!40000 ALTER TABLE `infrastructure_connections` DISABLE KEYS */;
/*!40000 ALTER TABLE `infrastructure_connections` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `infrastructure_reconciliation_runs`
--

DROP TABLE IF EXISTS `infrastructure_reconciliation_runs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `infrastructure_reconciliation_runs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `run_key` char(36) COLLATE utf8mb4_unicode_ci NOT NULL,
  `period` varchar(7) COLLATE utf8mb4_unicode_ci NOT NULL,
  `pop_id` bigint unsigned DEFAULT NULL,
  `legacy_metrics` json NOT NULL,
  `projection_metrics` json NOT NULL,
  `diff` json NOT NULL,
  `is_zero` tinyint(1) NOT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `trigger` varchar(16) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'manual',
  `kind` varchar(16) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'snapshot',
  `observed_at` timestamp NULL DEFAULT NULL,
  `evidence_version` smallint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `infrastructure_reconciliation_runs_pop_id_foreign` (`pop_id`),
  KEY `infrastructure_reconciliation_runs_created_by_foreign` (`created_by`),
  KEY `infrastructure_reconciliation_runs_period_run_key_index` (`period`,`run_key`),
  KEY `infra_reconciliation_observations` (`observed_at`,`trigger`,`kind`),
  CONSTRAINT `infrastructure_reconciliation_runs_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `infrastructure_reconciliation_runs_pop_id_foreign` FOREIGN KEY (`pop_id`) REFERENCES `pops` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `infrastructure_reconciliation_runs`
--

LOCK TABLES `infrastructure_reconciliation_runs` WRITE;
/*!40000 ALTER TABLE `infrastructure_reconciliation_runs` DISABLE KEYS */;
/*!40000 ALTER TABLE `infrastructure_reconciliation_runs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `infrastructure_recoveries`
--

DROP TABLE IF EXISTS `infrastructure_recoveries`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `infrastructure_recoveries` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `source_transaction_id` bigint unsigned NOT NULL,
  `retrieve_transaction_id` bigint unsigned NOT NULL,
  `task_id` bigint unsigned NOT NULL,
  `item_id` bigint unsigned NOT NULL,
  `roll_id` bigint unsigned DEFAULT NULL,
  `technician_id` bigint unsigned NOT NULL,
  `qty` decimal(12,2) NOT NULL,
  `verified_qty` decimal(12,2) DEFAULT NULL,
  `status` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending_inspection',
  `inspection_note` text COLLATE utf8mb4_unicode_ci,
  `inspected_by` bigint unsigned DEFAULT NULL,
  `inspected_at` timestamp NULL DEFAULT NULL,
  `recovered_custody_id` bigint unsigned DEFAULT NULL,
  `recovered_roll_id` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `infrastructure_recoveries_retrieve_transaction_id_unique` (`retrieve_transaction_id`),
  KEY `infrastructure_recoveries_source_transaction_id_foreign` (`source_transaction_id`),
  KEY `infrastructure_recoveries_task_id_foreign` (`task_id`),
  KEY `infrastructure_recoveries_item_id_foreign` (`item_id`),
  KEY `infrastructure_recoveries_roll_id_foreign` (`roll_id`),
  KEY `infrastructure_recoveries_technician_id_foreign` (`technician_id`),
  KEY `infrastructure_recoveries_inspected_by_foreign` (`inspected_by`),
  KEY `infrastructure_recoveries_recovered_custody_id_foreign` (`recovered_custody_id`),
  KEY `infrastructure_recoveries_recovered_roll_id_foreign` (`recovered_roll_id`),
  CONSTRAINT `infrastructure_recoveries_inspected_by_foreign` FOREIGN KEY (`inspected_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `infrastructure_recoveries_item_id_foreign` FOREIGN KEY (`item_id`) REFERENCES `items` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `infrastructure_recoveries_recovered_custody_id_foreign` FOREIGN KEY (`recovered_custody_id`) REFERENCES `technician_custody` (`id`) ON DELETE SET NULL,
  CONSTRAINT `infrastructure_recoveries_recovered_roll_id_foreign` FOREIGN KEY (`recovered_roll_id`) REFERENCES `inventory_rolls` (`id`) ON DELETE SET NULL,
  CONSTRAINT `infrastructure_recoveries_retrieve_transaction_id_foreign` FOREIGN KEY (`retrieve_transaction_id`) REFERENCES `inventory_transactions` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `infrastructure_recoveries_roll_id_foreign` FOREIGN KEY (`roll_id`) REFERENCES `inventory_rolls` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `infrastructure_recoveries_source_transaction_id_foreign` FOREIGN KEY (`source_transaction_id`) REFERENCES `inventory_transactions` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `infrastructure_recoveries_task_id_foreign` FOREIGN KEY (`task_id`) REFERENCES `tasks` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `infrastructure_recoveries_technician_id_foreign` FOREIGN KEY (`technician_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `infrastructure_recoveries`
--

LOCK TABLES `infrastructure_recoveries` WRITE;
/*!40000 ALTER TABLE `infrastructure_recoveries` DISABLE KEYS */;
/*!40000 ALTER TABLE `infrastructure_recoveries` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `internet_packages`
--

DROP TABLE IF EXISTS `internet_packages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `internet_packages` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `package_code` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `old_package_id` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `category` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `package_group` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `bandwidth_label` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `download_speed_mbps` decimal(8,2) DEFAULT NULL,
  `upload_speed_mbps` decimal(8,2) DEFAULT NULL,
  `contention_ratio` tinyint unsigned DEFAULT NULL,
  `monthly_price` decimal(12,2) NOT NULL,
  `ppn` decimal(5,2) NOT NULL DEFAULT '0.00',
  `discount_default` decimal(5,2) NOT NULL DEFAULT '0.00',
  `total_price` decimal(12,2) NOT NULL DEFAULT '0.00',
  `modem` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `features` json DEFAULT NULL,
  `max_users` int unsigned DEFAULT NULL,
  `max_additional_devices` int unsigned NOT NULL DEFAULT '0',
  `ip_address_type` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `contract_period_months` smallint unsigned DEFAULT NULL,
  `installation_fee` decimal(12,2) DEFAULT NULL,
  `installation_fee_label` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `profile` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `technical_profile` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `terms` text COLLATE utf8mb4_unicode_ci,
  `description` text COLLATE utf8mb4_unicode_ci,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `internet_packages_package_code_unique` (`package_code`),
  KEY `internet_packages_category_package_group_index` (`category`,`package_group`),
  KEY `internet_packages_is_active_index` (`is_active`),
  KEY `internet_packages_old_package_id_idx` (`old_package_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `internet_packages`
--

LOCK TABLES `internet_packages` WRITE;
/*!40000 ALTER TABLE `internet_packages` DISABLE KEYS */;
/*!40000 ALTER TABLE `internet_packages` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `inventory_balances`
--

DROP TABLE IF EXISTS `inventory_balances`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inventory_balances` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `pop_id` bigint unsigned NOT NULL,
  `item_id` bigint unsigned NOT NULL,
  `lot_no` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `qty` decimal(12,2) NOT NULL DEFAULT '0.00',
  `minimum_stock` decimal(12,2) DEFAULT NULL,
  `maximum_stock` decimal(12,2) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `inventory_balances_pop_id_item_id_lot_no_unique` (`pop_id`,`item_id`,`lot_no`),
  KEY `inventory_balances_item_id_index` (`item_id`),
  CONSTRAINT `inventory_balances_item_id_foreign` FOREIGN KEY (`item_id`) REFERENCES `items` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `inventory_balances_pop_id_foreign` FOREIGN KEY (`pop_id`) REFERENCES `pops` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `inventory_balances`
--

LOCK TABLES `inventory_balances` WRITE;
/*!40000 ALTER TABLE `inventory_balances` DISABLE KEYS */;
/*!40000 ALTER TABLE `inventory_balances` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `inventory_rolls`
--

DROP TABLE IF EXISTS `inventory_rolls`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inventory_rolls` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `item_id` bigint unsigned NOT NULL,
  `roll_code` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `vendor` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `length_total` decimal(10,2) NOT NULL,
  `length_remaining` decimal(10,2) NOT NULL,
  `unit_price_snapshot` decimal(12,2) DEFAULT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'received',
  `expired_at` timestamp NULL DEFAULT NULL,
  `current_pop_id` bigint unsigned DEFAULT NULL,
  `current_technician_id` bigint unsigned DEFAULT NULL,
  `issued_from_pop_id` bigint unsigned DEFAULT NULL,
  `received_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `inventory_rolls_roll_code_unique` (`roll_code`),
  KEY `inventory_rolls_item_id_foreign` (`item_id`),
  KEY `inventory_rolls_issued_from_pop_id_foreign` (`issued_from_pop_id`),
  KEY `inventory_rolls_status_index` (`status`),
  KEY `inventory_rolls_current_pop_id_index` (`current_pop_id`),
  KEY `inventory_rolls_current_technician_id_index` (`current_technician_id`),
  CONSTRAINT `inventory_rolls_current_pop_id_foreign` FOREIGN KEY (`current_pop_id`) REFERENCES `pops` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `inventory_rolls_current_technician_id_foreign` FOREIGN KEY (`current_technician_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `inventory_rolls_issued_from_pop_id_foreign` FOREIGN KEY (`issued_from_pop_id`) REFERENCES `pops` (`id`) ON DELETE SET NULL,
  CONSTRAINT `inventory_rolls_item_id_foreign` FOREIGN KEY (`item_id`) REFERENCES `items` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `inventory_rolls`
--

LOCK TABLES `inventory_rolls` WRITE;
/*!40000 ALTER TABLE `inventory_rolls` DISABLE KEYS */;
/*!40000 ALTER TABLE `inventory_rolls` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `inventory_serial_sales`
--

DROP TABLE IF EXISTS `inventory_serial_sales`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inventory_serial_sales` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `inventory_serial_id` bigint unsigned NOT NULL,
  `customer_id` bigint unsigned NOT NULL,
  `fop_task_id` bigint unsigned DEFAULT NULL,
  `price` decimal(12,2) NOT NULL,
  `created_by` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `inventory_serial_sales_inventory_serial_id_foreign` (`inventory_serial_id`),
  KEY `inventory_serial_sales_customer_id_foreign` (`customer_id`),
  KEY `inventory_serial_sales_fop_task_id_foreign` (`fop_task_id`),
  KEY `inventory_serial_sales_created_by_foreign` (`created_by`),
  CONSTRAINT `inventory_serial_sales_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `inventory_serial_sales_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `inventory_serial_sales_fop_task_id_foreign` FOREIGN KEY (`fop_task_id`) REFERENCES `fop_tasks` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `inventory_serial_sales_inventory_serial_id_foreign` FOREIGN KEY (`inventory_serial_id`) REFERENCES `inventory_serials` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `inventory_serial_sales`
--

LOCK TABLES `inventory_serial_sales` WRITE;
/*!40000 ALTER TABLE `inventory_serial_sales` DISABLE KEYS */;
/*!40000 ALTER TABLE `inventory_serial_sales` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `inventory_serials`
--

DROP TABLE IF EXISTS `inventory_serials`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inventory_serials` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `item_id` bigint unsigned NOT NULL,
  `serial_number` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `mac_address` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'received',
  `expired_at` timestamp NULL DEFAULT NULL,
  `condition` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT 'new',
  `condition_checked_at` timestamp NULL DEFAULT NULL,
  `condition_checked_by` bigint unsigned DEFAULT NULL,
  `ownership` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'company',
  `current_pop_id` bigint unsigned DEFAULT NULL,
  `current_network_node_id` bigint unsigned DEFAULT NULL,
  `current_mini_pop_id` bigint unsigned DEFAULT NULL,
  `current_infrastructure_pop_id` bigint unsigned DEFAULT NULL,
  `current_infrastructure_slot_id` bigint unsigned DEFAULT NULL,
  `current_infrastructure_port_id` bigint unsigned DEFAULT NULL,
  `current_technician_id` bigint unsigned DEFAULT NULL,
  `issued_from_pop_id` bigint unsigned DEFAULT NULL,
  `customer_id` bigint unsigned DEFAULT NULL,
  `fop_task_id` bigint unsigned DEFAULT NULL,
  `installed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `inventory_serials_serial_number_unique` (`serial_number`),
  KEY `inventory_serials_item_id_foreign` (`item_id`),
  KEY `inventory_serials_fop_task_id_foreign` (`fop_task_id`),
  KEY `inventory_serials_status_index` (`status`),
  KEY `inventory_serials_current_pop_id_index` (`current_pop_id`),
  KEY `inventory_serials_current_technician_id_index` (`current_technician_id`),
  KEY `inventory_serials_customer_id_index` (`customer_id`),
  KEY `inventory_serials_issued_from_pop_id_foreign` (`issued_from_pop_id`),
  KEY `inventory_serials_condition_checked_by_foreign` (`condition_checked_by`),
  KEY `inventory_serials_current_network_node_id_index` (`current_network_node_id`),
  KEY `inventory_serials_current_mini_pop_id_foreign` (`current_mini_pop_id`),
  KEY `inventory_serials_current_infrastructure_pop_id_foreign` (`current_infrastructure_pop_id`),
  KEY `inventory_serials_current_infrastructure_slot_id_foreign` (`current_infrastructure_slot_id`),
  KEY `inventory_serials_current_infrastructure_port_id_foreign` (`current_infrastructure_port_id`),
  CONSTRAINT `inventory_serials_condition_checked_by_foreign` FOREIGN KEY (`condition_checked_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `inventory_serials_current_infrastructure_pop_id_foreign` FOREIGN KEY (`current_infrastructure_pop_id`) REFERENCES `pops` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `inventory_serials_current_infrastructure_port_id_foreign` FOREIGN KEY (`current_infrastructure_port_id`) REFERENCES `network_nodes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `inventory_serials_current_infrastructure_slot_id_foreign` FOREIGN KEY (`current_infrastructure_slot_id`) REFERENCES `network_nodes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `inventory_serials_current_mini_pop_id_foreign` FOREIGN KEY (`current_mini_pop_id`) REFERENCES `pops` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `inventory_serials_current_network_node_id_foreign` FOREIGN KEY (`current_network_node_id`) REFERENCES `network_nodes` (`id`) ON DELETE SET NULL,
  CONSTRAINT `inventory_serials_current_pop_id_foreign` FOREIGN KEY (`current_pop_id`) REFERENCES `pops` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `inventory_serials_current_technician_id_foreign` FOREIGN KEY (`current_technician_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `inventory_serials_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE SET NULL,
  CONSTRAINT `inventory_serials_fop_task_id_foreign` FOREIGN KEY (`fop_task_id`) REFERENCES `fop_tasks` (`id`) ON DELETE SET NULL,
  CONSTRAINT `inventory_serials_issued_from_pop_id_foreign` FOREIGN KEY (`issued_from_pop_id`) REFERENCES `pops` (`id`) ON DELETE SET NULL,
  CONSTRAINT `inventory_serials_item_id_foreign` FOREIGN KEY (`item_id`) REFERENCES `items` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `inventory_serials`
--

LOCK TABLES `inventory_serials` WRITE;
/*!40000 ALTER TABLE `inventory_serials` DISABLE KEYS */;
/*!40000 ALTER TABLE `inventory_serials` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `inventory_transactions`
--

DROP TABLE IF EXISTS `inventory_transactions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inventory_transactions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `type` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `reference_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'TRF-/ISS-/REQ- — grouping label, BUKAN unique (satu transfer/issue bisa multi-lot/multi-baris)',
  `inventory_transfer_id` bigint unsigned DEFAULT NULL,
  `item_id` bigint unsigned NOT NULL,
  `lot_no` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'cuma kepake item tracking_type=batch — lihat rancangan-ui.md §3.8',
  `serial_id` bigint unsigned DEFAULT NULL,
  `roll_id` bigint unsigned DEFAULT NULL,
  `qty` decimal(12,2) NOT NULL,
  `entered_pack_qty` decimal(12,2) DEFAULT NULL,
  `unit_price_snapshot` decimal(12,2) DEFAULT NULL,
  `from_pop_id` bigint unsigned DEFAULT NULL,
  `from_network_node_id` bigint unsigned DEFAULT NULL,
  `to_pop_id` bigint unsigned DEFAULT NULL,
  `to_network_node_id` bigint unsigned DEFAULT NULL,
  `from_mini_pop_id` bigint unsigned DEFAULT NULL,
  `to_mini_pop_id` bigint unsigned DEFAULT NULL,
  `from_infrastructure_pop_id` bigint unsigned DEFAULT NULL,
  `to_infrastructure_pop_id` bigint unsigned DEFAULT NULL,
  `from_infrastructure_slot_id` bigint unsigned DEFAULT NULL,
  `to_infrastructure_slot_id` bigint unsigned DEFAULT NULL,
  `from_infrastructure_port_id` bigint unsigned DEFAULT NULL,
  `to_infrastructure_port_id` bigint unsigned DEFAULT NULL,
  `from_technician_id` bigint unsigned DEFAULT NULL,
  `to_technician_id` bigint unsigned DEFAULT NULL,
  `fop_task_id` bigint unsigned DEFAULT NULL,
  `reason` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `notes` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `evidence_file_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `resulting_status` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `source_inventory_transaction_id` bigint unsigned DEFAULT NULL,
  `source_custody_id` bigint unsigned DEFAULT NULL,
  `action_key` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `action_fingerprint` char(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `inventory_transactions_action_key_unique` (`action_key`),
  KEY `inventory_transactions_inventory_transfer_id_foreign` (`inventory_transfer_id`),
  KEY `inventory_transactions_serial_id_foreign` (`serial_id`),
  KEY `inventory_transactions_from_pop_id_foreign` (`from_pop_id`),
  KEY `inventory_transactions_to_pop_id_foreign` (`to_pop_id`),
  KEY `inventory_transactions_from_technician_id_foreign` (`from_technician_id`),
  KEY `inventory_transactions_to_technician_id_foreign` (`to_technician_id`),
  KEY `inventory_transactions_created_by_foreign` (`created_by`),
  KEY `inventory_transactions_type_index` (`type`),
  KEY `inventory_transactions_item_id_index` (`item_id`),
  KEY `inventory_transactions_reference_number_index` (`reference_number`),
  KEY `inventory_transactions_fop_task_id_index` (`fop_task_id`),
  KEY `inventory_transactions_roll_id_foreign` (`roll_id`),
  KEY `inventory_transactions_from_network_node_id_foreign` (`from_network_node_id`),
  KEY `inventory_transactions_source_inventory_transaction_id_foreign` (`source_inventory_transaction_id`),
  KEY `inventory_transactions_source_custody_id_foreign` (`source_custody_id`),
  KEY `inventory_transactions_from_mini_pop_id_foreign` (`from_mini_pop_id`),
  KEY `inventory_transactions_to_mini_pop_id_foreign` (`to_mini_pop_id`),
  KEY `inventory_transactions_from_infrastructure_pop_id_foreign` (`from_infrastructure_pop_id`),
  KEY `inventory_transactions_to_infrastructure_pop_id_foreign` (`to_infrastructure_pop_id`),
  KEY `inventory_transactions_from_infrastructure_slot_id_foreign` (`from_infrastructure_slot_id`),
  KEY `inventory_transactions_to_infrastructure_slot_id_foreign` (`to_infrastructure_slot_id`),
  KEY `inventory_transactions_from_infrastructure_port_id_foreign` (`from_infrastructure_port_id`),
  KEY `inventory_transactions_to_infrastructure_port_id_foreign` (`to_infrastructure_port_id`),
  KEY `inv_tx_item_serial_time_idx` (`item_id`,`serial_id`,`created_at`),
  KEY `inv_tx_item_roll_time_idx` (`item_id`,`roll_id`,`created_at`),
  KEY `inv_tx_item_topop_time_idx` (`item_id`,`to_pop_id`,`created_at`),
  KEY `inv_tx_item_frompop_time_idx` (`item_id`,`from_pop_id`,`created_at`),
  KEY `inv_tx_map_type_serial_idx` (`type`,`serial_id`),
  KEY `inv_tx_map_node_serial_type_item_idx` (`to_network_node_id`,`serial_id`,`type`,`item_id`),
  CONSTRAINT `inventory_transactions_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `inventory_transactions_fop_task_id_foreign` FOREIGN KEY (`fop_task_id`) REFERENCES `fop_tasks` (`id`) ON DELETE SET NULL,
  CONSTRAINT `inventory_transactions_from_infrastructure_pop_id_foreign` FOREIGN KEY (`from_infrastructure_pop_id`) REFERENCES `pops` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `inventory_transactions_from_infrastructure_port_id_foreign` FOREIGN KEY (`from_infrastructure_port_id`) REFERENCES `network_nodes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `inventory_transactions_from_infrastructure_slot_id_foreign` FOREIGN KEY (`from_infrastructure_slot_id`) REFERENCES `network_nodes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `inventory_transactions_from_mini_pop_id_foreign` FOREIGN KEY (`from_mini_pop_id`) REFERENCES `pops` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `inventory_transactions_from_network_node_id_foreign` FOREIGN KEY (`from_network_node_id`) REFERENCES `network_nodes` (`id`) ON DELETE SET NULL,
  CONSTRAINT `inventory_transactions_from_pop_id_foreign` FOREIGN KEY (`from_pop_id`) REFERENCES `pops` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `inventory_transactions_from_technician_id_foreign` FOREIGN KEY (`from_technician_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `inventory_transactions_inventory_transfer_id_foreign` FOREIGN KEY (`inventory_transfer_id`) REFERENCES `inventory_transfers` (`id`) ON DELETE SET NULL,
  CONSTRAINT `inventory_transactions_item_id_foreign` FOREIGN KEY (`item_id`) REFERENCES `items` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `inventory_transactions_roll_id_foreign` FOREIGN KEY (`roll_id`) REFERENCES `inventory_rolls` (`id`) ON DELETE SET NULL,
  CONSTRAINT `inventory_transactions_serial_id_foreign` FOREIGN KEY (`serial_id`) REFERENCES `inventory_serials` (`id`) ON DELETE SET NULL,
  CONSTRAINT `inventory_transactions_source_custody_id_foreign` FOREIGN KEY (`source_custody_id`) REFERENCES `technician_custody` (`id`) ON DELETE SET NULL,
  CONSTRAINT `inventory_transactions_source_inventory_transaction_id_foreign` FOREIGN KEY (`source_inventory_transaction_id`) REFERENCES `inventory_transactions` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `inventory_transactions_to_infrastructure_pop_id_foreign` FOREIGN KEY (`to_infrastructure_pop_id`) REFERENCES `pops` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `inventory_transactions_to_infrastructure_port_id_foreign` FOREIGN KEY (`to_infrastructure_port_id`) REFERENCES `network_nodes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `inventory_transactions_to_infrastructure_slot_id_foreign` FOREIGN KEY (`to_infrastructure_slot_id`) REFERENCES `network_nodes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `inventory_transactions_to_mini_pop_id_foreign` FOREIGN KEY (`to_mini_pop_id`) REFERENCES `pops` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `inventory_transactions_to_network_node_id_foreign` FOREIGN KEY (`to_network_node_id`) REFERENCES `network_nodes` (`id`) ON DELETE SET NULL,
  CONSTRAINT `inventory_transactions_to_pop_id_foreign` FOREIGN KEY (`to_pop_id`) REFERENCES `pops` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `inventory_transactions_to_technician_id_foreign` FOREIGN KEY (`to_technician_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `inventory_transactions`
--

LOCK TABLES `inventory_transactions` WRITE;
/*!40000 ALTER TABLE `inventory_transactions` DISABLE KEYS */;
/*!40000 ALTER TABLE `inventory_transactions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `inventory_transfers`
--

DROP TABLE IF EXISTS `inventory_transfers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inventory_transfers` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `reference_number` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'TRF-{tahun}-{4 digit}, global — lihat CLAUDE.md § Penomoran & ID',
  `from_pop_id` bigint unsigned NOT NULL,
  `to_pop_id` bigint unsigned NOT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'in_transit' COMMENT 'in_transit|received|received_partial',
  `created_by` bigint unsigned DEFAULT NULL,
  `received_by` bigint unsigned DEFAULT NULL,
  `received_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `inventory_transfers_reference_number_unique` (`reference_number`),
  KEY `inventory_transfers_from_pop_id_foreign` (`from_pop_id`),
  KEY `inventory_transfers_to_pop_id_foreign` (`to_pop_id`),
  KEY `inventory_transfers_created_by_foreign` (`created_by`),
  KEY `inventory_transfers_received_by_foreign` (`received_by`),
  KEY `inventory_transfers_status_index` (`status`),
  CONSTRAINT `inventory_transfers_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `inventory_transfers_from_pop_id_foreign` FOREIGN KEY (`from_pop_id`) REFERENCES `pops` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `inventory_transfers_received_by_foreign` FOREIGN KEY (`received_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `inventory_transfers_to_pop_id_foreign` FOREIGN KEY (`to_pop_id`) REFERENCES `pops` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `inventory_transfers`
--

LOCK TABLES `inventory_transfers` WRITE;
/*!40000 ALTER TABLE `inventory_transfers` DISABLE KEYS */;
/*!40000 ALTER TABLE `inventory_transfers` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `invoice_items`
--

DROP TABLE IF EXISTS `invoice_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `invoice_items` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `invoice_id` bigint unsigned NOT NULL,
  `revenue_category_id` bigint unsigned NOT NULL,
  `revenue_subcategory_id` bigint unsigned DEFAULT NULL,
  `category_name_snapshot` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `subcategory_name_snapshot` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `inventory_serial_sale_id` bigint unsigned DEFAULT NULL,
  `amount` decimal(12,2) NOT NULL,
  `sort_order` int unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `invoice_items_revenue_subcategory_id_foreign` (`revenue_subcategory_id`),
  KEY `invoice_items_invoice_id_sort_order_index` (`invoice_id`,`sort_order`),
  KEY `invoice_items_revenue_category_id_index` (`revenue_category_id`),
  KEY `invoice_items_inventory_serial_sale_id_foreign` (`inventory_serial_sale_id`),
  CONSTRAINT `invoice_items_inventory_serial_sale_id_foreign` FOREIGN KEY (`inventory_serial_sale_id`) REFERENCES `inventory_serial_sales` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `invoice_items_invoice_id_foreign` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE CASCADE,
  CONSTRAINT `invoice_items_revenue_category_id_foreign` FOREIGN KEY (`revenue_category_id`) REFERENCES `revenue_categories` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `invoice_items_revenue_subcategory_id_foreign` FOREIGN KEY (`revenue_subcategory_id`) REFERENCES `revenue_subcategories` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `invoice_items`
--

LOCK TABLES `invoice_items` WRITE;
/*!40000 ALTER TABLE `invoice_items` DISABLE KEYS */;
/*!40000 ALTER TABLE `invoice_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `invoices`
--

DROP TABLE IF EXISTS `invoices`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `invoices` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `invoice_number` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `invoice_type` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `manual_category` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `manual_subtype_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `old_invoice_id` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `old_cost_id` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `old_request_id` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_id` bigint unsigned NOT NULL,
  `pop_id` bigint unsigned NOT NULL,
  `customer_service_id` bigint unsigned NOT NULL,
  `internet_package_id` bigint unsigned NOT NULL,
  `billing_period` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `issue_date` date NOT NULL,
  `due_date` date NOT NULL,
  `subtotal` decimal(12,2) NOT NULL,
  `discount` decimal(12,2) NOT NULL DEFAULT '0.00',
  `ppn` decimal(12,2) NOT NULL DEFAULT '0.00',
  `total_amount` decimal(12,2) NOT NULL,
  `paid_amount` decimal(12,2) NOT NULL DEFAULT '0.00',
  `remaining_amount` decimal(12,2) NOT NULL,
  `invoice_status` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'belum_dibayar',
  `written_off_at` timestamp NULL DEFAULT NULL,
  `written_off_by` bigint unsigned DEFAULT NULL,
  `written_off_amount` decimal(15,2) DEFAULT NULL,
  `write_off_reason` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `write_off_reversed_at` timestamp NULL DEFAULT NULL,
  `write_off_reversed_by` bigint unsigned DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `prorate_amount` decimal(12,2) DEFAULT NULL,
  `extra_cable_fee` decimal(12,2) DEFAULT NULL,
  `other_fee` decimal(12,2) DEFAULT NULL,
  `extra_installation_fee` decimal(12,2) DEFAULT NULL,
  `extra_pole_fee` decimal(12,2) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `invoices_invoice_number_unique` (`invoice_number`),
  KEY `invoices_created_by_foreign` (`created_by`),
  KEY `invoices_customer_period_type_idx` (`customer_id`,`billing_period`,`invoice_type`),
  KEY `invoices_old_invoice_id_idx` (`old_invoice_id`),
  KEY `invoices_old_cost_id_idx` (`old_cost_id`),
  KEY `invoices_old_request_id_idx` (`old_request_id`),
  KEY `invoices_pop_period_idx` (`pop_id`,`billing_period`),
  KEY `invoices_pop_issue_idx` (`pop_id`,`issue_date`),
  KEY `invoices_status_due_idx` (`invoice_status`,`due_date`),
  KEY `invoices_written_off_by_foreign` (`written_off_by`),
  KEY `invoices_written_off_at_idx` (`written_off_at`),
  KEY `invoices_customer_service_id_foreign` (`customer_service_id`),
  KEY `invoices_internet_package_id_foreign` (`internet_package_id`),
  KEY `invoices_write_off_reversed_by_foreign` (`write_off_reversed_by`),
  KEY `invoices_write_off_reversed_at_idx` (`write_off_reversed_at`),
  KEY `invoices_customer_issue_date_index` (`customer_id`,`issue_date`),
  KEY `invoices_period_total_idx` (`billing_period`,`total_amount`),
  KEY `invoices_status_period_due_idx` (`invoice_status`,`billing_period`,`due_date`),
  KEY `invoices_issue_date_idx` (`issue_date`),
  KEY `invoices_worksheet_unpaid_idx` (`invoice_status`,`customer_id`,`remaining_amount`),
  CONSTRAINT `invoices_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `invoices_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `invoices_customer_service_id_foreign` FOREIGN KEY (`customer_service_id`) REFERENCES `customer_services` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `invoices_internet_package_id_foreign` FOREIGN KEY (`internet_package_id`) REFERENCES `internet_packages` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `invoices_pop_id_foreign` FOREIGN KEY (`pop_id`) REFERENCES `pops` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `invoices_write_off_reversed_by_foreign` FOREIGN KEY (`write_off_reversed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `invoices_written_off_by_foreign` FOREIGN KEY (`written_off_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `invoices`
--

LOCK TABLES `invoices` WRITE;
/*!40000 ALTER TABLE `invoices` DISABLE KEYS */;
/*!40000 ALTER TABLE `invoices` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `isolation_actions`
--

DROP TABLE IF EXISTS `isolation_actions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `isolation_actions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `isolation_case_id` bigint unsigned NOT NULL,
  `action_type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `idempotency_key` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `attempt_number` int unsigned NOT NULL DEFAULT '1',
  `requested_by` bigint unsigned DEFAULT NULL,
  `executed_by` bigint unsigned DEFAULT NULL,
  `started_at` timestamp NULL DEFAULT NULL,
  `finished_at` timestamp NULL DEFAULT NULL,
  `result_code` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `result_message` text COLLATE utf8mb4_unicode_ci,
  `device_reference` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `metadata` json DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `isolation_actions_idempotency_key_unique` (`idempotency_key`),
  KEY `isolation_actions_requested_by_foreign` (`requested_by`),
  KEY `isolation_actions_executed_by_foreign` (`executed_by`),
  KEY `isolation_actions_isolation_case_id_action_type_index` (`isolation_case_id`,`action_type`),
  CONSTRAINT `isolation_actions_executed_by_foreign` FOREIGN KEY (`executed_by`) REFERENCES `users` (`id`),
  CONSTRAINT `isolation_actions_isolation_case_id_foreign` FOREIGN KEY (`isolation_case_id`) REFERENCES `isolation_cases` (`id`) ON DELETE CASCADE,
  CONSTRAINT `isolation_actions_requested_by_foreign` FOREIGN KEY (`requested_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `isolation_actions`
--

LOCK TABLES `isolation_actions` WRITE;
/*!40000 ALTER TABLE `isolation_actions` DISABLE KEYS */;
/*!40000 ALTER TABLE `isolation_actions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `isolation_case_invoices`
--

DROP TABLE IF EXISTS `isolation_case_invoices`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `isolation_case_invoices` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `isolation_case_id` bigint unsigned NOT NULL,
  `invoice_id` bigint unsigned NOT NULL,
  `amount_at_link` decimal(15,2) NOT NULL,
  `created_at` timestamp NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `isolation_case_invoices_isolation_case_id_invoice_id_unique` (`isolation_case_id`,`invoice_id`),
  KEY `isolation_case_invoices_invoice_id_foreign` (`invoice_id`),
  CONSTRAINT `isolation_case_invoices_invoice_id_foreign` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE CASCADE,
  CONSTRAINT `isolation_case_invoices_isolation_case_id_foreign` FOREIGN KEY (`isolation_case_id`) REFERENCES `isolation_cases` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `isolation_case_invoices`
--

LOCK TABLES `isolation_case_invoices` WRITE;
/*!40000 ALTER TABLE `isolation_case_invoices` DISABLE KEYS */;
/*!40000 ALTER TABLE `isolation_case_invoices` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `isolation_cases`
--

DROP TABLE IF EXISTS `isolation_cases`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `isolation_cases` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `case_number` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `customer_id` bigint unsigned NOT NULL,
  `service_id` bigint unsigned NOT NULL,
  `pop_id` bigint unsigned NOT NULL,
  `status` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `trigger_type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `admin_decision` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `admin_decision_note` text COLLATE utf8mb4_unicode_ci,
  `admin_decision_until` date DEFAULT NULL,
  `admin_decided_by` bigint unsigned DEFAULT NULL,
  `admin_decided_at` timestamp NULL DEFAULT NULL,
  `billing_period` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `outstanding_amount_at_creation` decimal(15,2) NOT NULL DEFAULT '0.00',
  `current_outstanding_amount` decimal(15,2) NOT NULL DEFAULT '0.00',
  `detected_at` timestamp NOT NULL,
  `isolation_started_at` timestamp NULL DEFAULT NULL,
  `suspended_at` timestamp NULL DEFAULT NULL,
  `paid_at` timestamp NULL DEFAULT NULL,
  `restoration_started_at` timestamp NULL DEFAULT NULL,
  `restored_at` timestamp NULL DEFAULT NULL,
  `closed_at` timestamp NULL DEFAULT NULL,
  `cancelled_at` timestamp NULL DEFAULT NULL,
  `cancellation_reason` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `active_slot` tinyint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `isolation_cases_case_number_unique` (`case_number`),
  UNIQUE KEY `isolation_cases_service_active_unique` (`service_id`,`active_slot`),
  KEY `isolation_cases_customer_id_foreign` (`customer_id`),
  KEY `isolation_cases_status_index` (`status`),
  KEY `isolation_cases_pop_id_status_index` (`pop_id`,`status`),
  KEY `isolation_cases_admin_decided_by_foreign` (`admin_decided_by`),
  CONSTRAINT `isolation_cases_admin_decided_by_foreign` FOREIGN KEY (`admin_decided_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `isolation_cases_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `isolation_cases_pop_id_foreign` FOREIGN KEY (`pop_id`) REFERENCES `pops` (`id`),
  CONSTRAINT `isolation_cases_service_id_foreign` FOREIGN KEY (`service_id`) REFERENCES `customer_services` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `isolation_cases`
--

LOCK TABLES `isolation_cases` WRITE;
/*!40000 ALTER TABLE `isolation_cases` DISABLE KEYS */;
/*!40000 ALTER TABLE `isolation_cases` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `isolation_events`
--

DROP TABLE IF EXISTS `isolation_events`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `isolation_events` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `isolation_case_id` bigint unsigned NOT NULL,
  `event_type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `from_status` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `to_status` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `actor_type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `actor_id` bigint unsigned DEFAULT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `metadata` json DEFAULT NULL,
  `occurred_at` timestamp NOT NULL,
  `created_at` timestamp NOT NULL,
  PRIMARY KEY (`id`),
  KEY `isolation_events_actor_id_foreign` (`actor_id`),
  KEY `isolation_events_isolation_case_id_occurred_at_index` (`isolation_case_id`,`occurred_at`),
  CONSTRAINT `isolation_events_actor_id_foreign` FOREIGN KEY (`actor_id`) REFERENCES `users` (`id`),
  CONSTRAINT `isolation_events_isolation_case_id_foreign` FOREIGN KEY (`isolation_case_id`) REFERENCES `isolation_cases` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `isolation_events`
--

LOCK TABLES `isolation_events` WRITE;
/*!40000 ALTER TABLE `isolation_events` DISABLE KEYS */;
/*!40000 ALTER TABLE `isolation_events` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `item_categories`
--

DROP TABLE IF EXISTS `item_categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `item_categories` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `default_unit` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pcs',
  `equipment_class` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pasif',
  `is_customer_extra_device` tinyint(1) NOT NULL DEFAULT '0',
  `is_system` tinyint(1) NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `sort_order` int unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `is_operational` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`),
  UNIQUE KEY `item_categories_code_unique` (`code`),
  KEY `item_categories_is_active_sort_order_index` (`is_active`,`sort_order`)
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `item_categories`
--

LOCK TABLES `item_categories` WRITE;
/*!40000 ALTER TABLE `item_categories` DISABLE KEYS */;
INSERT INTO `item_categories` VALUES (1,'splitter_odp','Splitter / ODP','pcs','pasif',0,1,1,10,'2026-11-26 15:49:26','2026-11-26 15:49:26',1),(2,'kabel_dropcore','Kabel Dropcore','meter','pasif',0,1,1,20,'2026-11-26 15:49:26','2026-11-26 15:49:26',1),(3,'patch_cord','Patch Cord','pcs','pasif',0,1,1,30,'2026-11-26 15:49:26','2026-11-26 15:49:26',1),(4,'media_converter','Media Converter','pcs','aktif',0,1,1,40,'2026-11-26 15:49:26','2026-11-26 15:49:26',1),(5,'antena_radio','Antena / Radio','pcs','aktif',0,1,1,50,'2026-11-26 15:49:26','2026-11-26 15:49:26',1),(6,'aksesoris_pasang','Aksesoris Pemasangan','pcs','pasif',0,1,1,60,'2026-11-26 15:49:26','2026-11-26 15:49:26',1),(7,'lainnya','Lainnya','pcs','pasif',0,1,1,70,'2026-11-26 15:49:26','2026-11-26 15:49:26',1),(8,'stb','Set Top Box (STB)','pcs','aktif',1,0,1,48,'2026-11-26 15:51:36','2026-11-26 15:51:36',1),(9,'customer_router','Router Pelanggan','pcs','aktif',1,0,1,49,'2026-11-26 15:51:36','2026-11-26 15:51:36',1),(10,'merchandise_marketing','Merchandise Marketing','pcs','pasif',0,1,1,90,'2026-11-26 15:52:32','2026-11-26 15:52:32',0);
/*!40000 ALTER TABLE `item_categories` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `items`
--

DROP TABLE IF EXISTS `items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `items` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `short_specification` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `item_category_id` bigint unsigned DEFAULT NULL,
  `tracking_type` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'quantity',
  `auto_generate_serial` tinyint(1) NOT NULL DEFAULT '0',
  `ownership_mode` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'installable',
  `equipment_class_override` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `meter_per_roll` decimal(10,2) DEFAULT NULL,
  `pack_size` decimal(10,2) DEFAULT NULL,
  `minimum_length` decimal(10,2) DEFAULT NULL,
  `unit` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `infrastructure_node_type_id` bigint unsigned DEFAULT NULL,
  `infrastructure_location_kind` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `items_code_unique` (`code`),
  KEY `items_item_category_id_is_active_index` (`item_category_id`,`is_active`),
  KEY `items_tracking_type_index` (`tracking_type`),
  KEY `items_infrastructure_node_type_id_foreign` (`infrastructure_node_type_id`),
  CONSTRAINT `items_infrastructure_node_type_id_foreign` FOREIGN KEY (`infrastructure_node_type_id`) REFERENCES `network_node_types` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `items_item_category_id_foreign` FOREIGN KEY (`item_category_id`) REFERENCES `item_categories` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `items`
--

LOCK TABLES `items` WRITE;
/*!40000 ALTER TABLE `items` DISABLE KEYS */;
/*!40000 ALTER TABLE `items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `job_batches`
--

DROP TABLE IF EXISTS `job_batches`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `job_batches` (
  `id` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `total_jobs` int NOT NULL,
  `pending_jobs` int NOT NULL,
  `failed_jobs` int NOT NULL,
  `failed_job_ids` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `options` mediumtext COLLATE utf8mb4_unicode_ci,
  `cancelled_at` int DEFAULT NULL,
  `created_at` int NOT NULL,
  `finished_at` int DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `job_batches`
--

LOCK TABLES `job_batches` WRITE;
/*!40000 ALTER TABLE `job_batches` DISABLE KEYS */;
/*!40000 ALTER TABLE `job_batches` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `jobs`
--

DROP TABLE IF EXISTS `jobs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `jobs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `queue` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `payload` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `attempts` tinyint unsigned NOT NULL,
  `reserved_at` int unsigned DEFAULT NULL,
  `available_at` int unsigned NOT NULL,
  `created_at` int unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `jobs_queue_index` (`queue`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `jobs`
--

LOCK TABLES `jobs` WRITE;
/*!40000 ALTER TABLE `jobs` DISABLE KEYS */;
/*!40000 ALTER TABLE `jobs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `manual_article_revisions`
--

DROP TABLE IF EXISTS `manual_article_revisions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `manual_article_revisions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `manual_article_id` bigint unsigned NOT NULL,
  `version` int unsigned NOT NULL,
  `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `category` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `summary` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL,
  `body_markdown` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `required_permission` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `route_names` json DEFAULT NULL,
  `edited_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `manual_article_revisions_manual_article_id_version_unique` (`manual_article_id`,`version`),
  KEY `manual_article_revisions_edited_by_foreign` (`edited_by`),
  CONSTRAINT `manual_article_revisions_edited_by_foreign` FOREIGN KEY (`edited_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `manual_article_revisions_manual_article_id_foreign` FOREIGN KEY (`manual_article_id`) REFERENCES `manual_articles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `manual_article_revisions`
--

LOCK TABLES `manual_article_revisions` WRITE;
/*!40000 ALTER TABLE `manual_article_revisions` DISABLE KEYS */;
/*!40000 ALTER TABLE `manual_article_revisions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `manual_articles`
--

DROP TABLE IF EXISTS `manual_articles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `manual_articles` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `slug` varchar(160) COLLATE utf8mb4_unicode_ci NOT NULL,
  `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `category` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `summary` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL,
  `body_markdown` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `required_permission` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `route_names` json DEFAULT NULL,
  `published_revision_id` bigint unsigned DEFAULT NULL,
  `published_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `manual_articles_slug_unique` (`slug`),
  KEY `manual_articles_created_by_foreign` (`created_by`),
  KEY `manual_articles_updated_by_foreign` (`updated_by`),
  KEY `manual_articles_category_published_revision_id_index` (`category`,`published_revision_id`),
  CONSTRAINT `manual_articles_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `manual_articles_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `manual_articles`
--

LOCK TABLES `manual_articles` WRITE;
/*!40000 ALTER TABLE `manual_articles` DISABLE KEYS */;
/*!40000 ALTER TABLE `manual_articles` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `migrations`
--

DROP TABLE IF EXISTS `migrations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `migrations` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `migration` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `batch` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=356 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `migrations`
--

LOCK TABLES `migrations` WRITE;
/*!40000 ALTER TABLE `migrations` DISABLE KEYS */;
INSERT INTO `migrations` VALUES (1,'0001_01_01_000000_create_users_table',1),(2,'0001_01_01_000001_create_cache_table',1),(3,'0001_01_01_000002_create_jobs_table',1),(4,'2026_06_09_000001_create_region_master_tables',1),(5,'2026_06_09_000002_create_internet_packages_table',1),(6,'2026_06_09_000003_create_subscription_statuses_table',1),(7,'2026_06_09_035326_create_customers_table',1),(8,'2026_06_09_120000_migrate_customer_status_values_to_subscription_status_codes',1),(9,'2026_06_09_140000_add_extended_fields_to_customers_table',1),(10,'2026_06_09_150000_add_document_fields_to_customers_table',1),(11,'2026_06_10_000001_create_roles_table',1),(12,'2026_06_10_000002_create_permissions_table',1),(13,'2026_06_10_000003_add_role_id_to_users_table',1),(14,'2026_06_10_000004_create_role_permissions_table',1),(15,'2026_06_11_000001_create_pops_table',1),(16,'2026_06_11_101527_create_user_pops_table',1),(17,'2026_06_11_102408_create_internet_packages_table',1),(18,'2026_06_11_104026_add_prefix_fields_to_pops_table',1),(19,'2026_06_11_104034_create_pop_sequences_table',1),(20,'2026_06_11_113811_add_legacy_internet_package_fields_noop',1),(21,'2026_06_11_120000_update_customers_table_s3_t001',1),(22,'2026_06_11_130000_create_customer_addresses_table',1),(23,'2026_06_11_140000_create_customer_services_table',1),(24,'2026_06_12_105255_create_import_batches_table',1),(25,'2026_06_12_105256_create_import_errors_table',1),(26,'2026_06_12_131251_create_audit_logs_table',1),(27,'2026_06_12_132728_create_invoices_table',1),(28,'2026_06_13_000001_create_payments_table',1),(29,'2026_06_13_104704_create_customer_surveys_table',1),(30,'2026_06_13_110000_create_customer_installations_table',1),(31,'2026_06_13_120000_create_customer_devices_table',1),(32,'2026_06_13_130000_create_customer_documents_table',1),(33,'2026_06_15_000001_create_customer_technical_details_table',1),(34,'2026_06_15_000002_add_legacy_ids_to_billing_and_packages_tables',1),(35,'2026_06_15_132037_alter_ppn_column_to_nominal',1),(36,'2026_06_16_103000_add_extended_attributes_to_customer_relations',1),(37,'2026_06_16_170000_fill_missing_customer_regions',1),(38,'2026_06_17_101250_add_olt_slot_to_customers_table',1),(39,'2026_06_17_104310_add_missing_technical_fields_to_details_table',1),(40,'2026_06_17_105359_add_cid_olt_slot_to_customer_technical_details_table',1),(41,'2026_06_17_120000_add_olt_vlan_fields_to_customer_technical_details',1),(42,'2026_06_17_130000_add_multi_surveyor_house_photo_to_customer_surveys',1),(43,'2026_06_17_140000_add_activated_by_user_id_to_customer_services',1),(44,'2026_06_17_150000_add_multi_technician_to_customer_installations',1),(45,'2026_06_17_150000_add_other_fee_to_invoices_table',1),(46,'2026_06_17_160000_add_other_fee_to_customer_services_table',1),(47,'2026_06_17_161046_create_distributions_table',1),(48,'2026_06_17_170019_add_name_to_distributions_table',1),(49,'2026_06_18_084816_update_distributions_unique_index',1),(50,'2026_06_18_093000_add_distribution_id_to_customers_table',1),(51,'2026_06_18_120000_add_old_request_id_to_customers_table',1),(52,'2026_06_19_111228_alter_cid_column_in_customers_table',1),(53,'2026_06_19_140908_make_distribution_code_globally_unique',1),(54,'2026_06_19_144751_enlarge_cid_column_on_customers_table',1),(55,'2026_06_20_134635_insert_workflow_subscription_statuses',1),(56,'2026_06_20_134914_add_workflow_timestamps_to_survey_and_installations',1),(57,'2026_06_20_135016_add_contract_type_to_customer_services',1),(58,'2026_06_22_142617_add_contract_and_signature_photo_to_customer_installations_table',1),(59,'2026_06_23_000001_create_features_table',1),(60,'2026_06_23_000002_create_actions_table',1),(61,'2026_06_23_000003_alter_permissions_table_add_feature_action_ids',1),(62,'2026_06_23_143019_alter_roles_table_add_code_and_is_system',1),(63,'2026_06_23_144420_create_user_role_scopes_table',1),(64,'2026_06_23_144431_create_user_role_scope_targets_table',1),(65,'2026_06_23_144621_migrate_user_pops_to_user_role_scopes',1),(66,'2026_06_24_000001_create_tasks_table',1),(67,'2026_06_24_000002_create_task_teams_table',1),(68,'2026_06_24_000003_create_task_checklist_templates_table',1),(69,'2026_06_24_000004_create_task_checklists_table',1),(70,'2026_06_24_000005_create_task_evidences_table',1),(71,'2026_06_27_104414_create_customer_status_logs_table',1),(72,'2026_06_27_132732_add_fop_review_columns_to_tasks_table',1),(73,'2026_06_27_143712_create_notifications_table',1),(74,'2026_06_27_160000_create_workflow_transition_permissions_table',1),(75,'2026_06_29_111948_remove_legacy_task_permissions',1),(76,'2026_06_30_000001_create_fop_tasks_table',1),(77,'2026_06_30_000002_create_fop_task_user_table',1),(78,'2026_06_30_153441_add_fields_to_fop_tasks_table',1),(79,'2026_07_01_105316_add_task_id_to_fop_tasks_table',1),(80,'2026_07_01_110148_migrate_fop_tasks_category_to_task_type',1),(81,'2026_07_01_111156_update_task_type_values_to_uppercase',1),(82,'2026_07_01_152851_create_task_maintenances_table',1),(83,'2026_07_01_160949_add_composite_indexes_to_tasks_tables',1),(84,'2026_07_02_133000_add_invoice_type_to_invoices_table',1),(85,'2026_07_02_140000_add_structured_passive_device_fields_to_customer_technical_details',1),(86,'2026_07_04_091633_remove_default_from_invoice_type_column',1),(87,'2026_07_04_091731_add_duplicate_guard_indexes_to_invoices_and_payments',1),(88,'2026_07_06_082619_create_fop_task_teams_table',1),(89,'2026_07_06_082620_create_fop_task_team_user_table',1),(90,'2026_07_06_082621_add_team_id_to_fop_tasks_table',1),(91,'2026_07_06_110154_drop_pop_id_from_fop_task_teams_table',1),(92,'2026_07_07_083106_add_priority_to_tasks_table',1),(93,'2026_07_07_154528_add_mini_pop_id_to_customers_table',1),(94,'2026_07_08_120000_create_package_sla_settings_table',1),(95,'2026_07_08_120001_add_handling_sla_hours_to_fop_tasks_table',1),(96,'2026_07_09_000000_migrate_rbac_permissions',1),(97,'2026_07_10_000001_add_manual_override_to_fop_tasks_table',1),(98,'2026_07_10_000002_add_index_to_fop_tasks_task_date',1),(99,'2026_07_11_000001_add_report_deferred_to_tasks_table',1),(100,'2026_07_16_000000_cleanup_obsolete_rbac_permissions',1),(101,'2026_07_17_000001_create_fop_task_status_history_table',1),(102,'2026_07_18_000001_create_task_reports_table',1),(103,'2026_07_18_163955_add_device_retrieved_at_to_customer_devices_table',1),(104,'2026_07_19_000001_migrate_reschedule_status_to_pending',1),(105,'2026_07_20_000001_unify_fop_task_status_with_task_status',1),(106,'2026_07_20_141841_scope_customer_code_unique_to_pop',1),(107,'2026_07_21_164556_add_invoice_period_unique_index_to_invoices',1),(108,'2026_07_22_000001_add_cancel_reason_to_fop_tasks_table',1),(109,'2026_07_22_164035_add_performance_indexes_phase3',1),(110,'2026_07_23_000001_create_tickets_table',1),(111,'2026_07_23_000002_create_ticket_attachments_table',1),(112,'2026_07_23_000003_create_ticket_histories_table',1),(113,'2026_07_23_091106_create_persons_table',1),(114,'2026_07_23_091107_add_person_id_to_customers_table',1),(115,'2026_07_23_101056_gel1_cleanup_customers_schema',1),(116,'2026_07_24_000001_add_customer_snapshot_to_tickets_table',1),(117,'2026_07_24_135019_add_rejected_at_terminated_at_to_customers',1),(118,'2026_07_24_143128_add_notification_type_to_notifications',1),(119,'2026_07_24_145737_add_customer_search_prefix_indexes',1),(120,'2026_07_25_000001_create_ticket_issue_categories_table',1),(121,'2026_07_25_000002_add_issue_category_id_to_tickets_table',1),(122,'2026_07_25_000003_add_handler_and_status_to_tickets_table',1),(123,'2026_07_28_000001_add_noc_checked_at_to_tickets_table',1),(124,'2026_07_29_000001_add_resolved_at_to_tickets_table',1),(125,'2026_07_29_000002_add_customer_village_to_tickets_table',1),(126,'2026_07_29_000003_drop_noc_checked_at_from_tickets_table',1),(127,'2026_07_29_000004_rebackfill_resolved_at_for_fop_tickets',1),(128,'2026_07_31_000001_add_requested_installation_date_to_customer_surveys_table',1),(129,'2026_07_31_000002_create_items_table',1),(130,'2026_07_31_000003_create_task_materials_table',1),(131,'2026_08_01_000001_create_item_categories_table',1),(132,'2026_08_01_000002_link_items_and_task_materials_to_item_categories',1),(133,'2026_08_01_000003_create_work_tools_table',1),(134,'2026_08_01_000004_create_task_work_tools_table',1),(135,'2026_08_01_000005_add_registration_and_admin_filter_actor_fields',1),(136,'2026_08_01_000006_change_registration_date_to_datetime_on_customers',1),(137,'2026_08_03_085713_add_telegram_chat_id_to_users_table',1),(138,'2026_08_03_090927_drop_invoice_date_amount_unique_index_from_payments_table',1),(139,'2026_08_03_090928_create_payment_batches_table',1),(140,'2026_08_03_090929_add_payment_batch_id_to_payments_table',1),(141,'2026_08_03_090930_create_payment_number_sequences_table',1),(142,'2026_08_03_090931_add_reject_columns_to_payments_table',1),(143,'2026_08_03_120001_add_collector_id_to_customers_table',1),(144,'2026_08_03_120002_add_collector_columns_to_payments_table',1),(145,'2026_08_03_130001_change_payments_status_default_to_valid',1),(146,'2026_08_03_140001_add_overpay_amount_to_payments_table',1),(147,'2026_08_04_135419_add_index_tickets_handler_status_and_payments_invoice_status',1),(148,'2026_08_05_091143_add_sla_fields_to_tickets_table',1),(149,'2026_08_06_140732_drop_task_evidences_table',1),(150,'2026_08_07_102131_add_sla_breach_notified_at_to_fop_tasks_table',1),(151,'2026_08_07_144209_add_completed_by_to_tasks_table',1),(152,'2026_08_08_102434_create_collector_deposits_table',1),(153,'2026_08_08_102435_add_collector_deposit_id_to_payments_table',1),(154,'2026_08_08_112259_create_collector_visits_table',1),(155,'2026_08_08_144022_create_payment_receipts_table',1),(156,'2026_08_10_150437_allow_many_receipt_rows_per_bundle_file',1),(157,'2026_08_10_154725_add_idempotency_key_to_payments_table',1),(158,'2026_08_13_090000_remove_ktp_photo_from_customers',1),(159,'2026_08_14_100001_create_cash_deposits_table',1),(160,'2026_08_14_100002_add_cash_deposit_id_to_money_sources',1),(161,'2026_08_14_100003_seed_cash_ledger_zero_point',1),(162,'2026_08_18_100001_add_bank_details_to_payments_table',1),(163,'2026_08_18_100002_create_customer_balance_mutations_table',1),(164,'2026_08_20_100000_create_webhook_outbox_table',1),(165,'2026_08_22_104846_add_idempotency_key_and_request_hash_to_audit_logs_table',1),(166,'2026_08_22_120000_drop_ip_address_columns',1),(167,'2026_08_25_100000_create_customer_portal_accounts_table',1),(168,'2026_08_25_100001_create_customer_portal_tokens_table',1),(169,'2026_08_26_100000_create_customer_qr_tokens_table',1),(170,'2026_08_26_100001_create_qr_scan_logs_table',1),(171,'2026_08_27_100000_add_pin_columns_to_customer_qr_tokens_table',1),(172,'2026_08_29_090000_create_staff_portal_tokens_table',1),(173,'2026_09_02_100001_add_inventory_columns_to_items_table',1),(174,'2026_09_02_100002_add_equipment_class_to_item_categories_table',1),(175,'2026_09_02_100003_create_inventory_balances_table',1),(176,'2026_09_02_100004_create_inventory_serials_table',1),(177,'2026_09_02_100005_create_inventory_transfers_table',1),(178,'2026_09_02_100006_create_inventory_transactions_table',1),(179,'2026_09_02_100007_create_technician_custody_table',1),(180,'2026_09_02_100008_add_lot_no_to_task_materials_table',1),(181,'2026_09_02_100009_add_unit_price_snapshot_to_technician_custody_table',1),(182,'2026_09_02_100010_add_selected_inventory_serial_id_to_customer_installations_table',1),(183,'2026_09_02_100011_add_issued_from_pop_id_for_custody_scoping',1),(184,'2026_09_03_100001_add_evidence_file_path_to_inventory_transactions_table',1),(185,'2026_09_03_100002_create_stock_requests_table',1),(186,'2026_09_03_100003_create_stock_request_items_table',1),(187,'2026_09_07_110420_add_qty_fulfilled_to_stock_request_items_table',1),(188,'2026_09_08_211123_add_actor_index_to_ticket_histories_table',1),(189,'2026_09_09_100001_create_revenue_categories_table',1),(190,'2026_09_09_100002_create_revenue_subcategories_table',1),(191,'2026_09_09_100003_create_invoice_items_table',1),(192,'2026_09_09_150445_add_is_batch_to_ticket_issue_categories_table',1),(193,'2026_09_09_150504_add_batch_and_reporter_fields_to_tickets_table',1),(194,'2026_09_09_150522_create_ticket_batch_members_table',1),(195,'2026_09_11_085042_create_package_categories_table',1),(196,'2026_09_11_153718_create_customer_acquisitions_table',1),(197,'2026_09_12_090113_add_is_package_restricted_to_roles_table',1),(198,'2026_09_12_090114_create_agents_table',1),(199,'2026_09_12_090115_add_sales_agent_referral_fk_to_customers_table',1),(200,'2026_09_12_090115_create_restricted_packages_table',1),(201,'2026_09_12_132645_add_installation_fee_approval_role_id_to_package_categories_table',1),(202,'2026_09_12_132646_add_installation_fee_to_customer_acquisitions_table',1),(203,'2026_09_14_082307_add_installation_fee_invoice_id_to_customer_acquisitions_table',1),(204,'2026_09_14_103408_widen_status_column_on_customers_table',1),(205,'2026_09_14_110000_add_pending_initial_invoice_to_customers_table',1),(206,'2026_09_15_140001_add_meter_per_roll_to_items_table',1),(207,'2026_09_15_140002_create_inventory_rolls_table',1),(208,'2026_09_15_140003_add_roll_id_to_inventory_transactions_table',1),(209,'2026_09_15_140004_add_roll_fields_to_customer_installations_table',1),(210,'2026_09_15_150001_add_minimum_length_to_items_table',1),(211,'2026_09_17_090739_add_condition_to_inventory_serials_table',1),(212,'2026_09_17_090740_add_resulting_status_to_inventory_transactions_table',1),(213,'2026_09_17_100001_add_auto_generate_serial_to_items_table',1),(214,'2026_09_19_100000_create_task_device_retrievals_table',1),(215,'2026_09_21_100000_create_device_retrieval_logs_table',1),(216,'2026_09_22_100000_add_write_off_columns_to_invoices_table',1),(217,'2026_09_22_100001_create_period_closings_table',1),(218,'2026_09_23_085400_add_manual_invoice_columns_to_invoices_table',1),(219,'2026_09_23_085612_create_customer_package_changes_table',1),(220,'2026_09_23_085758_create_bank_accounts_table',1),(221,'2026_09_23_085759_add_bank_account_and_sender_name_to_payments_table',1),(222,'2026_09_23_131132_remove_collector_report_close_reopen_permissions',1),(223,'2026_09_23_132923_create_customer_termination_reasons_table',1),(224,'2026_09_23_132943_add_termination_fields_to_customers_table',1),(225,'2026_09_23_154045_create_customer_billing_waivers_table',1),(226,'2026_09_24_103221_add_source_to_customer_balance_mutations_table',1),(227,'2026_09_24_103248_add_balance_used_amount_to_payments_table',1),(228,'2026_09_26_100000_create_task_creq_details_table',1),(229,'2026_09_26_110000_promote_lapor_nanti_to_task_status',1),(230,'2026_09_28_100000_add_unique_task_id_to_task_creq_details_table',1),(231,'2026_09_28_100100_add_work_finished_at_to_tasks_table',1),(232,'2026_09_28_110000_restrict_delete_on_invoice_and_payment_parents',1),(233,'2026_09_28_120000_add_invoice_id_to_task_creq_details_table',1),(234,'2026_09_28_120000_add_write_off_reversal_columns_to_invoices_table',1),(235,'2026_09_29_000001_add_revision_to_customer_balance_mutations_table',1),(236,'2026_10_01_000001_create_warehouse_pop_pics_table',1),(237,'2026_10_02_084341_remove_retired_noc_worksheet_tab_features',1),(238,'2026_10_05_000001_add_collected_by_role_to_payments_table',1),(239,'2026_10_05_100000_add_customer_issue_date_index_to_invoices_table',1),(240,'2026_10_05_100000_add_qr_attendance_columns_to_tasks_table',1),(241,'2026_10_05_140131_create_number_sequences_table',1),(242,'2026_10_06_075209_remove_legacy_permissions_without_code',1),(243,'2026_10_06_081411_add_difficulty_level_to_customer_surveys_table',1),(244,'2026_10_06_084116_add_is_optional_to_task_work_tools_table',1),(245,'2026_10_06_085000_drop_is_optional_from_task_work_tools_table',1),(246,'2026_10_06_130550_move_legacy_insidental_invoices_to_manual',1),(247,'2026_10_08_100000_add_target_pop_id_to_task_creq_details_table',1),(248,'2026_10_09_090000_add_ownership_to_inventory_serials_table',1),(249,'2026_10_09_090100_add_acquisition_source_to_customer_devices_table',1),(250,'2026_10_09_090200_create_inventory_serial_sales_table',1),(251,'2026_10_09_090300_add_jual_modem_revenue_subcategory',1),(252,'2026_10_09_090400_add_modem_acquisition_choice_to_customer_installations_table',1),(253,'2026_10_10_090000_create_task_maintenance_billing_details_table',1),(254,'2026_10_10_090100_create_task_billing_items_table',1),(255,'2026_10_12_110000_create_network_node_types_table',1),(256,'2026_10_12_110100_create_network_nodes_table',1),(257,'2026_10_12_110200_create_network_node_ports_table',1),(258,'2026_10_12_110300_reshape_odps_into_network_nodes',1),(259,'2026_10_12_110400_add_current_network_node_id_to_inventory_serials_table',1),(260,'2026_10_12_110500_add_network_node_columns_to_inventory_transactions_table',1),(261,'2026_10_12_110600_create_infrastructure_balances_table',1),(262,'2026_10_13_102217_reconcile_legacy_network_odp_permissions',1),(263,'2026_10_13_111617_create_network_port_assignments_table',1),(264,'2026_10_13_111823_reconcile_legacy_network_port_usage',1),(265,'2026_10_13_112437_create_olt_slots_table',1),(266,'2026_10_13_135806_create_network_node_type_rules_table',1),(267,'2026_10_13_140545_backfill_default_network_node_type_rules',1),(268,'2026_10_13_142233_reconcile_legacy_customer_odp_ports',1),(269,'2026_10_13_142515_add_release_note_to_network_port_assignments',1),(270,'2026_10_13_143040_mark_seeded_olt_items_as_infrastructure_assets',1),(271,'2026_10_13_145033_add_infrastructure_node_type_to_items',1),(272,'2026_10_14_000001_add_feeder_node_type_and_fix_olt_rules',1),(273,'2026_10_14_102842_create_manual_articles_table',1),(274,'2026_10_14_102852_create_manual_article_revisions_table',1),(275,'2026_10_14_120000_reconcile_olt_slots_chassis_node_id',1),(276,'2026_10_15_100000_add_max_additional_devices_to_internet_packages_table',1),(277,'2026_10_15_100100_create_customer_additional_devices_table',1),(278,'2026_10_15_105650_add_uplink_node_id_to_pops_table',1),(279,'2026_10_16_145129_add_unique_task_id_to_fop_tasks_table',1),(280,'2026_10_16_150018_create_infrastructure_recoveries_table',1),(281,'2026_10_16_150021_add_infrastructure_movement_refs_to_inventory_transactions_table',1),(282,'2026_10_16_154451_add_verified_qty_to_infrastructure_recoveries_table',1),(283,'2026_10_16_161357_create_task_infrastructure_actions_table',1),(284,'2026_10_17_082508_add_target_port_to_network_port_assignments_table',1),(285,'2026_10_17_100000_add_is_customer_extra_device_to_item_categories_table',1),(286,'2026_10_17_100100_add_inventory_serial_columns_to_customer_additional_devices_table',1),(287,'2026_10_17_100200_add_extra_device_shortage_to_installations_table',1),(288,'2026_10_17_100300_add_extra_devices_reported_at_to_customer_installations_table',1),(289,'2026_10_20_155450_backfill_customer_extra_device_item_categories',1),(290,'2026_10_20_161709_add_customer_router_item_category',1),(291,'2026_10_20_161931_align_netso1g_additional_device_limit',1),(292,'2026_10_21_000001_create_infrastructure_slots_and_ports',1),(293,'2026_10_21_000002_create_infrastructure_connections_and_mappings',1),(294,'2026_10_21_000003_add_infrastructure_scope_to_fop_tasks',1),(295,'2026_10_21_000004_add_exact_infrastructure_asset_locations',1),(296,'2026_10_21_000005_add_exact_work_locations_to_infrastructure_actions',1),(297,'2026_10_21_000006_add_exact_locations_to_infrastructure_balances',1),(298,'2026_10_21_000007_create_infrastructure_reconciliation_runs_table',1),(299,'2026_10_21_000008_remove_backbone_feeder_drop_cable_node_types',1),(300,'2026_10_21_150331_add_observation_metadata_to_infrastructure_reconciliation_runs',1),(301,'2026_10_21_150332_repair_infrastructure_action_endpoint_foreign_keys',1),(302,'2026_10_22_101146_add_exact_pop_asset_locations',1),(303,'2026_10_22_120000_create_customer_cable_crossings_table',1),(304,'2026_10_22_120001_create_customer_cable_crossing_points_table',1),(305,'2026_10_23_000001_deactivate_unapproved_network_node_types',1),(306,'2026_10_23_000002_deactivate_legacy_pon_card_node_types',1),(307,'2026_10_23_000003_delete_core_router_node_type',1),(308,'2026_10_23_000004_delete_remaining_legacy_node_types',1),(309,'2026_10_23_100000_create_network_node_action_views_table',1),(310,'2026_10_23_100100_add_device_network_node_id_to_task_infrastructure_actions_table',1),(311,'2026_10_24_000001_add_position_columns_and_types_to_network_nodes',1),(312,'2026_10_24_000002_retarget_location_foreign_keys_to_network_nodes',1),(313,'2026_10_24_121233_add_source_custody_id_to_task_materials_table',1),(314,'2026_10_25_000001_drop_olt_slots_table',1),(315,'2026_10_26_091249_create_branch_inventory_sales_tables',1),(316,'2026_10_26_095720_normalize_branch_inventory_sale_payment_status',1),(317,'2026_10_28_083128_create_user_table_preferences_table',1),(318,'2026_10_28_120000_add_dashboard_performance_indexes_to_invoices',1),(319,'2026_10_28_130000_add_stock_as_of_indexes_to_inventory_transactions',1),(320,'2026_10_28_133808_add_performance_indexes_to_payments_table',1),(321,'2026_10_29_150855_add_is_advance_payment_to_payments_table',1),(322,'2026_10_30_092219_add_short_specification_to_items_table',1),(323,'2026_10_30_161227_add_marketing_fields_to_stock_requests_table',1),(324,'2026_10_31_100000_remove_not_due_from_branch_inventory_sale_payment_status',1),(325,'2026_10_31_104411_add_is_operational_to_item_categories_table',1),(326,'2026_10_31_120000_revoke_branch_sale_permissions_from_branch_roles',1),(327,'2026_11_01_000001_add_pack_size_to_items_table',1),(328,'2026_11_01_000002_add_entered_pack_qty_to_inventory_transactions_table',1),(329,'2026_11_01_090000_add_inventory_serial_sale_id_to_invoice_items_table',1),(330,'2026_11_05_113900_add_listing_order_and_transition_indexes',1),(331,'2026_11_05_150000_add_expired_at_for_technician_custody_auto_expire',1),(332,'2026_11_06_105048_create_pengajuan_barang_table',1),(333,'2026_11_06_105049_create_pengajuan_barang_items_table',1),(334,'2026_11_07_083546_add_is_pengajuan_barang_approver_to_users_table',1),(335,'2026_11_07_113435_create_push_subscriptions_table',1),(336,'2026_11_07_113435_increase_push_subscriptions_endpoint_length',1),(337,'2026_11_07_154256_create_push_deliveries_table',1),(338,'2026_11_07_161037_add_map_deploy_indexes_to_inventory_transactions_table',1),(339,'2026_11_07_162525_add_worksheet_unpaid_index_to_invoices_table',1),(340,'2026_11_07_162635_add_worksheet_unassigned_index_to_customers_table',1),(341,'2026_11_09_103000_add_device_name_and_user_agent_to_push_subscriptions_table',1),(342,'2026_11_14_100000_create_task_member_releases_table',1),(343,'2026_11_14_120000_add_extra_device_serial_ids_to_customer_installations_table',1),(344,'2026_11_17_100000_remove_qr_scan_logs_and_webpush_dashboard_features',1),(345,'2026_11_18_085123_add_review_columns_to_task_device_retrievals_table',1),(346,'2026_11_18_085124_add_retrieval_waived_to_customer_devices_table',1),(347,'2026_11_18_085125_create_device_retrieval_comments_table',1),(348,'2026_11_19_160000_create_isolation_cases_table',1),(349,'2026_11_19_160001_create_isolation_case_invoices_table',1),(350,'2026_11_19_160002_create_isolation_events_table',1),(351,'2026_11_19_160003_create_isolation_actions_table',1),(352,'2026_11_19_170000_add_admin_decision_to_isolation_cases_table',1),(353,'2026_11_23_140202_add_badge_color_to_ticket_issue_categories_table',1),(354,'2026_11_24_100000_add_tree_path_columns_to_network_nodes_table',1),(355,'2026_11_24_143048_convert_company_asset_items_to_infrastructure_asset',1);
/*!40000 ALTER TABLE `migrations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `network_node_action_views`
--

DROP TABLE IF EXISTS `network_node_action_views`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `network_node_action_views` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `network_node_id` bigint unsigned NOT NULL,
  `seen_at` timestamp NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `network_node_action_views_user_id_network_node_id_unique` (`user_id`,`network_node_id`),
  KEY `network_node_action_views_network_node_id_foreign` (`network_node_id`),
  CONSTRAINT `network_node_action_views_network_node_id_foreign` FOREIGN KEY (`network_node_id`) REFERENCES `network_nodes` (`id`) ON DELETE CASCADE,
  CONSTRAINT `network_node_action_views_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `network_node_action_views`
--

LOCK TABLES `network_node_action_views` WRITE;
/*!40000 ALTER TABLE `network_node_action_views` DISABLE KEYS */;
/*!40000 ALTER TABLE `network_node_action_views` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `network_node_ports`
--

DROP TABLE IF EXISTS `network_node_ports`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `network_node_ports` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `network_node_id` bigint unsigned NOT NULL,
  `number` smallint unsigned NOT NULL,
  `is_used` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `network_node_ports_network_node_id_number_unique` (`network_node_id`,`number`),
  KEY `network_node_ports_network_node_id_is_used_index` (`network_node_id`,`is_used`),
  CONSTRAINT `network_node_ports_network_node_id_foreign` FOREIGN KEY (`network_node_id`) REFERENCES `network_nodes` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `network_node_ports`
--

LOCK TABLES `network_node_ports` WRITE;
/*!40000 ALTER TABLE `network_node_ports` DISABLE KEYS */;
/*!40000 ALTER TABLE `network_node_ports` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `network_node_type_rules`
--

DROP TABLE IF EXISTS `network_node_type_rules`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `network_node_type_rules` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `child_type_id` bigint unsigned NOT NULL,
  `parent_type_id` bigint unsigned DEFAULT NULL,
  `anchor_pop_type` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `network_node_type_rules_child_type_id_parent_type_id_unique` (`child_type_id`,`parent_type_id`),
  UNIQUE KEY `network_node_type_rules_child_type_id_anchor_pop_type_unique` (`child_type_id`,`anchor_pop_type`),
  KEY `network_node_type_rules_parent_type_id_foreign` (`parent_type_id`),
  CONSTRAINT `network_node_type_rules_child_type_id_foreign` FOREIGN KEY (`child_type_id`) REFERENCES `network_node_types` (`id`) ON DELETE CASCADE,
  CONSTRAINT `network_node_type_rules_parent_type_id_foreign` FOREIGN KEY (`parent_type_id`) REFERENCES `network_node_types` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `network_node_type_rules`
--

LOCK TABLES `network_node_type_rules` WRITE;
/*!40000 ALTER TABLE `network_node_type_rules` DISABLE KEYS */;
INSERT INTO `network_node_type_rules` VALUES (1,1,NULL,'mini_pop','2026-11-26 15:51:22','2026-11-26 15:51:22'),(2,1,NULL,'cabang','2026-11-26 15:51:22','2026-11-26 15:51:22'),(6,4,NULL,'mini_pop','2026-11-26 15:51:37','2026-11-26 15:51:37'),(7,5,1,NULL,'2026-11-26 15:52:17','2026-11-26 15:52:17'),(8,6,5,NULL,'2026-11-26 15:52:17','2026-11-26 15:52:17'),(9,7,4,NULL,'2026-11-26 15:52:17','2026-11-26 15:52:17'),(10,8,7,NULL,'2026-11-26 15:52:17','2026-11-26 15:52:17');
/*!40000 ALTER TABLE `network_node_type_rules` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `network_node_types`
--

DROP TABLE IF EXISTS `network_node_types`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `network_node_types` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `has_ports` tinyint(1) NOT NULL DEFAULT '0',
  `monitors_capacity` tinyint(1) NOT NULL DEFAULT '0',
  `max_ports` smallint unsigned DEFAULT NULL,
  `red_zone_threshold` tinyint unsigned DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `sort_order` int NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `network_node_types_code_unique` (`code`)
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `network_node_types`
--

LOCK TABLES `network_node_types` WRITE;
/*!40000 ALTER TABLE `network_node_types` DISABLE KEYS */;
INSERT INTO `network_node_types` VALUES (1,'olt_chassis','Chassis OLT',0,0,NULL,NULL,1,35,'2026-11-26 15:51:22','2026-11-26 15:51:22'),(4,'switch_mini_pop','Switch Mini POP',1,0,NULL,NULL,1,5,'2026-11-26 15:51:37','2026-11-26 15:51:37'),(5,'olt_slot','Slot OLT',0,0,NULL,NULL,1,36,'2026-11-26 15:52:17','2026-11-26 15:52:17'),(6,'olt_pon','PON',0,0,NULL,NULL,1,37,'2026-11-26 15:52:17','2026-11-26 15:52:17'),(7,'switch_slot','Slot Switch',0,0,NULL,NULL,1,38,'2026-11-26 15:52:17','2026-11-26 15:52:17'),(8,'switch_port','Port Switch',0,0,NULL,NULL,1,39,'2026-11-26 15:52:17','2026-11-26 15:52:17');
/*!40000 ALTER TABLE `network_node_types` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `network_nodes`
--

DROP TABLE IF EXISTS `network_nodes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `network_nodes` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `parent_id` bigint unsigned DEFAULT NULL,
  `anchor_pop_id` bigint unsigned DEFAULT NULL,
  `path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `depth` smallint unsigned DEFAULT NULL,
  `root_pop_id` bigint unsigned DEFAULT NULL,
  `path_label` text COLLATE utf8mb4_unicode_ci,
  `node_type_id` bigint unsigned NOT NULL,
  `code` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `number` smallint unsigned DEFAULT NULL,
  `name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `capacity` int DEFAULT NULL,
  `address` text COLLATE utf8mb4_unicode_ci,
  `village` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `district` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `city` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `latitude` decimal(10,7) DEFAULT NULL,
  `longitude` decimal(10,7) DEFAULT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `notes` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `capacity_unit` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_logical` tinyint(1) NOT NULL DEFAULT '0',
  `record_status` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `red_zone_threshold` tinyint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `network_nodes_code_unique` (`code`),
  UNIQUE KEY `network_nodes_parent_number_unique` (`parent_id`,`number`),
  KEY `network_nodes_parent_id_index` (`parent_id`),
  KEY `network_nodes_anchor_pop_id_index` (`anchor_pop_id`),
  KEY `network_nodes_node_type_id_index` (`node_type_id`),
  KEY `network_nodes_path_index` (`path`),
  KEY `network_nodes_root_pop_id_node_type_id_index` (`root_pop_id`,`node_type_id`),
  KEY `network_nodes_status_index` (`status`),
  CONSTRAINT `network_nodes_anchor_pop_id_foreign` FOREIGN KEY (`anchor_pop_id`) REFERENCES `pops` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `network_nodes_node_type_id_foreign` FOREIGN KEY (`node_type_id`) REFERENCES `network_node_types` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `network_nodes_parent_id_foreign` FOREIGN KEY (`parent_id`) REFERENCES `network_nodes` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `network_nodes`
--

LOCK TABLES `network_nodes` WRITE;
/*!40000 ALTER TABLE `network_nodes` DISABLE KEYS */;
/*!40000 ALTER TABLE `network_nodes` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `network_port_assignments`
--

DROP TABLE IF EXISTS `network_port_assignments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `network_port_assignments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `network_node_port_id` bigint unsigned NOT NULL,
  `customer_id` bigint unsigned DEFAULT NULL,
  `target_node_id` bigint unsigned DEFAULT NULL,
  `manual_label` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `active_key` tinyint unsigned DEFAULT NULL,
  `assigned_by` bigint unsigned DEFAULT NULL,
  `released_by` bigint unsigned DEFAULT NULL,
  `assigned_at` timestamp NOT NULL,
  `released_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `release_note` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `target_port_id` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `network_port_active_unique` (`network_node_port_id`,`active_key`),
  UNIQUE KEY `network_customer_active_unique` (`customer_id`,`active_key`),
  UNIQUE KEY `network_target_active_unique` (`target_node_id`,`active_key`),
  UNIQUE KEY `network_assignment_target_port_active_unique` (`target_port_id`,`active_key`),
  KEY `network_port_assignments_assigned_by_foreign` (`assigned_by`),
  KEY `network_port_assignments_released_by_foreign` (`released_by`),
  CONSTRAINT `network_port_assignments_assigned_by_foreign` FOREIGN KEY (`assigned_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `network_port_assignments_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `network_port_assignments_network_node_port_id_foreign` FOREIGN KEY (`network_node_port_id`) REFERENCES `network_node_ports` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `network_port_assignments_released_by_foreign` FOREIGN KEY (`released_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `network_port_assignments_target_node_id_foreign` FOREIGN KEY (`target_node_id`) REFERENCES `network_nodes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `network_port_assignments_target_port_id_foreign` FOREIGN KEY (`target_port_id`) REFERENCES `network_node_ports` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `network_port_assignments`
--

LOCK TABLES `network_port_assignments` WRITE;
/*!40000 ALTER TABLE `network_port_assignments` DISABLE KEYS */;
/*!40000 ALTER TABLE `network_port_assignments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `notifications`
--

DROP TABLE IF EXISTS `notifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `notifications` (
  `id` char(36) COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `notification_type` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `notifiable_type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `notifiable_id` bigint unsigned NOT NULL,
  `data` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `read_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `notifications_notifiable_type_notifiable_id_index` (`notifiable_type`,`notifiable_id`),
  KEY `notifications_unread_idx` (`notifiable_id`,`notifiable_type`,`read_at`),
  KEY `notifications_notification_type_idx` (`notification_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `notifications`
--

LOCK TABLES `notifications` WRITE;
/*!40000 ALTER TABLE `notifications` DISABLE KEYS */;
/*!40000 ALTER TABLE `notifications` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `number_sequences`
--

DROP TABLE IF EXISTS `number_sequences`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `number_sequences` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `key` varchar(191) COLLATE utf8mb4_unicode_ci NOT NULL,
  `value` bigint unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `number_sequences_key_unique` (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `number_sequences`
--

LOCK TABLES `number_sequences` WRITE;
/*!40000 ALTER TABLE `number_sequences` DISABLE KEYS */;
/*!40000 ALTER TABLE `number_sequences` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `package_categories`
--

DROP TABLE IF EXISTS `package_categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `package_categories` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `installation_fee_approval_role_id` bigint unsigned DEFAULT NULL,
  `sort_order` int unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `package_categories_name_unique` (`name`),
  KEY `package_categories_is_active_sort_order_index` (`is_active`,`sort_order`),
  KEY `package_categories_installation_fee_approval_role_id_foreign` (`installation_fee_approval_role_id`),
  CONSTRAINT `package_categories_installation_fee_approval_role_id_foreign` FOREIGN KEY (`installation_fee_approval_role_id`) REFERENCES `roles` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `package_categories`
--

LOCK TABLES `package_categories` WRITE;
/*!40000 ALTER TABLE `package_categories` DISABLE KEYS */;
INSERT INTO `package_categories` VALUES (1,'Paket Home Broadband',1,NULL,10,'2026-11-26 15:50:26','2026-11-26 15:50:26'),(2,'Paket Bisnis Broadband',1,NULL,20,'2026-11-26 15:50:26','2026-11-26 15:50:26'),(3,'Paket Bisnis UKM',1,NULL,30,'2026-11-26 15:50:26','2026-11-26 15:50:26'),(4,'Paket Bisnis Dedicated',1,NULL,40,'2026-11-26 15:50:26','2026-11-26 15:50:26');
/*!40000 ALTER TABLE `package_categories` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `package_sla_settings`
--

DROP TABLE IF EXISTS `package_sla_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `package_sla_settings` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `internet_package_id` bigint unsigned NOT NULL,
  `task_type` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `sla_duration` int unsigned NOT NULL,
  `sla_unit` enum('hour','day') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'day',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `package_sla_settings_internet_package_id_task_type_unique` (`internet_package_id`,`task_type`),
  KEY `package_sla_settings_created_by_foreign` (`created_by`),
  KEY `package_sla_settings_updated_by_foreign` (`updated_by`),
  CONSTRAINT `package_sla_settings_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `package_sla_settings_internet_package_id_foreign` FOREIGN KEY (`internet_package_id`) REFERENCES `internet_packages` (`id`) ON DELETE CASCADE,
  CONSTRAINT `package_sla_settings_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `package_sla_settings`
--

LOCK TABLES `package_sla_settings` WRITE;
/*!40000 ALTER TABLE `package_sla_settings` DISABLE KEYS */;
/*!40000 ALTER TABLE `package_sla_settings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `password_reset_tokens`
--

DROP TABLE IF EXISTS `password_reset_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `password_reset_tokens` (
  `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `token` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `password_reset_tokens`
--

LOCK TABLES `password_reset_tokens` WRITE;
/*!40000 ALTER TABLE `password_reset_tokens` DISABLE KEYS */;
/*!40000 ALTER TABLE `password_reset_tokens` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `payment_batches`
--

DROP TABLE IF EXISTS `payment_batches`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `payment_batches` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `idempotency_key` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `submitted_by` bigint unsigned NOT NULL,
  `collector_id` bigint unsigned DEFAULT NULL,
  `submitted_at` timestamp NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `payment_batches_idempotency_key_unique` (`idempotency_key`),
  KEY `payment_batches_submitted_by_foreign` (`submitted_by`),
  KEY `payment_batches_collector_id_foreign` (`collector_id`),
  CONSTRAINT `payment_batches_collector_id_foreign` FOREIGN KEY (`collector_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `payment_batches_submitted_by_foreign` FOREIGN KEY (`submitted_by`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `payment_batches`
--

LOCK TABLES `payment_batches` WRITE;
/*!40000 ALTER TABLE `payment_batches` DISABLE KEYS */;
/*!40000 ALTER TABLE `payment_batches` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `payment_number_sequences`
--

DROP TABLE IF EXISTS `payment_number_sequences`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `payment_number_sequences` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `period_code` varchar(6) COLLATE utf8mb4_unicode_ci NOT NULL,
  `current_number` int unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `payment_number_sequences_period_code_unique` (`period_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `payment_number_sequences`
--

LOCK TABLES `payment_number_sequences` WRITE;
/*!40000 ALTER TABLE `payment_number_sequences` DISABLE KEYS */;
/*!40000 ALTER TABLE `payment_number_sequences` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `payment_receipts`
--

DROP TABLE IF EXISTS `payment_receipts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `payment_receipts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `payment_id` bigint unsigned DEFAULT NULL,
  `pop_id` bigint unsigned DEFAULT NULL,
  `uploaded_by` bigint unsigned NOT NULL,
  `original_filename` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `path` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `mime_type` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `size_bytes` bigint unsigned DEFAULT NULL,
  `checksum` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `match_method` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `detected_number` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `attempts` tinyint unsigned NOT NULL DEFAULT '0',
  `last_error` text COLLATE utf8mb4_unicode_ci,
  `matched_by` bigint unsigned DEFAULT NULL,
  `matched_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `payment_receipts_checksum_payment_id_unique` (`checksum`,`payment_id`),
  KEY `payment_receipts_payment_id_foreign` (`payment_id`),
  KEY `payment_receipts_pop_id_foreign` (`pop_id`),
  KEY `payment_receipts_uploaded_by_foreign` (`uploaded_by`),
  KEY `payment_receipts_matched_by_foreign` (`matched_by`),
  KEY `payment_receipts_status_created_at_index` (`status`,`created_at`),
  KEY `payment_receipts_status_index` (`status`),
  CONSTRAINT `payment_receipts_matched_by_foreign` FOREIGN KEY (`matched_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `payment_receipts_payment_id_foreign` FOREIGN KEY (`payment_id`) REFERENCES `payments` (`id`) ON DELETE SET NULL,
  CONSTRAINT `payment_receipts_pop_id_foreign` FOREIGN KEY (`pop_id`) REFERENCES `pops` (`id`) ON DELETE SET NULL,
  CONSTRAINT `payment_receipts_uploaded_by_foreign` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `payment_receipts`
--

LOCK TABLES `payment_receipts` WRITE;
/*!40000 ALTER TABLE `payment_receipts` DISABLE KEYS */;
/*!40000 ALTER TABLE `payment_receipts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `payments`
--

DROP TABLE IF EXISTS `payments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `payments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `payment_number` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `idempotency_key` varchar(191) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `old_payment_id` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `old_transaction_id` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `old_request_id` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `billing_period` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `received_by_old` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `deposited_by_old` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `invoice_id` bigint unsigned NOT NULL,
  `payment_batch_id` bigint unsigned DEFAULT NULL,
  `collector_deposit_id` bigint unsigned DEFAULT NULL,
  `cash_deposit_id` bigint unsigned DEFAULT NULL,
  `customer_id` bigint unsigned NOT NULL,
  `pop_id` bigint unsigned NOT NULL,
  `payment_date` date NOT NULL,
  `collected_date` date DEFAULT NULL,
  `payment_method` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `bank_account_id` bigint unsigned DEFAULT NULL,
  `bank_name` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `account_number` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sender_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `amount` decimal(12,2) NOT NULL,
  `balance_used_amount` decimal(12,2) NOT NULL DEFAULT '0.00',
  `overpay_amount` decimal(12,2) DEFAULT NULL,
  `is_advance_payment` tinyint(1) NOT NULL DEFAULT '0',
  `received_by` bigint unsigned DEFAULT NULL,
  `collected_by` bigint unsigned DEFAULT NULL,
  `collected_by_role` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `proof_file` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `payment_status` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'valid',
  `reject_reason` text COLLATE utf8mb4_unicode_ci,
  `rejected_at` timestamp NULL DEFAULT NULL,
  `rejected_by` bigint unsigned DEFAULT NULL,
  `note` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `payments_payment_number_unique` (`payment_number`),
  UNIQUE KEY `payments_idempotency_key_unique` (`idempotency_key`),
  KEY `payments_received_by_foreign` (`received_by`),
  KEY `payments_old_payment_id_idx` (`old_payment_id`),
  KEY `payments_old_transaction_id_idx` (`old_transaction_id`),
  KEY `payments_old_request_id_idx` (`old_request_id`),
  KEY `payments_pop_date_idx` (`pop_id`,`payment_date`),
  KEY `payments_status_date_idx` (`payment_status`,`payment_date`),
  KEY `payments_customer_date_idx` (`customer_id`,`payment_date`),
  KEY `payments_invoice_id_idx` (`invoice_id`),
  KEY `payments_payment_batch_id_foreign` (`payment_batch_id`),
  KEY `payments_rejected_by_foreign` (`rejected_by`),
  KEY `payments_collected_by_foreign` (`collected_by`),
  KEY `payments_invoice_status_idx` (`invoice_id`,`payment_status`),
  KEY `payments_collector_deposit_id_foreign` (`collector_deposit_id`),
  KEY `payments_cash_deposit_id_foreign` (`cash_deposit_id`),
  KEY `payments_bank_account_id_foreign` (`bank_account_id`),
  KEY `payments_status_date_amount_idx` (`payment_status`,`payment_date`,`amount`),
  KEY `payments_payment_date_idx` (`payment_date`),
  CONSTRAINT `payments_bank_account_id_foreign` FOREIGN KEY (`bank_account_id`) REFERENCES `bank_accounts` (`id`) ON DELETE SET NULL,
  CONSTRAINT `payments_cash_deposit_id_foreign` FOREIGN KEY (`cash_deposit_id`) REFERENCES `cash_deposits` (`id`) ON DELETE SET NULL,
  CONSTRAINT `payments_collected_by_foreign` FOREIGN KEY (`collected_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `payments_collector_deposit_id_foreign` FOREIGN KEY (`collector_deposit_id`) REFERENCES `collector_deposits` (`id`) ON DELETE SET NULL,
  CONSTRAINT `payments_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `payments_invoice_id_foreign` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE CASCADE,
  CONSTRAINT `payments_payment_batch_id_foreign` FOREIGN KEY (`payment_batch_id`) REFERENCES `payment_batches` (`id`) ON DELETE SET NULL,
  CONSTRAINT `payments_pop_id_foreign` FOREIGN KEY (`pop_id`) REFERENCES `pops` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `payments_received_by_foreign` FOREIGN KEY (`received_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `payments_rejected_by_foreign` FOREIGN KEY (`rejected_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `payments`
--

LOCK TABLES `payments` WRITE;
/*!40000 ALTER TABLE `payments` DISABLE KEYS */;
/*!40000 ALTER TABLE `payments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `pengajuan_barang`
--

DROP TABLE IF EXISTS `pengajuan_barang`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pengajuan_barang` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `nomor_request` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `pengaju_id` bigint unsigned NOT NULL,
  `nama_kegiatan` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `pop_id` bigint unsigned NOT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'menunggu_fop',
  `decided_by` bigint unsigned DEFAULT NULL,
  `decided_at` timestamp NULL DEFAULT NULL,
  `rejection_reason` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `pengajuan_barang_nomor_request_unique` (`nomor_request`),
  KEY `pengajuan_barang_pengaju_id_foreign` (`pengaju_id`),
  KEY `pengajuan_barang_decided_by_foreign` (`decided_by`),
  KEY `pengajuan_barang_status_index` (`status`),
  KEY `pengajuan_barang_pop_id_index` (`pop_id`),
  CONSTRAINT `pengajuan_barang_decided_by_foreign` FOREIGN KEY (`decided_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `pengajuan_barang_pengaju_id_foreign` FOREIGN KEY (`pengaju_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `pengajuan_barang_pop_id_foreign` FOREIGN KEY (`pop_id`) REFERENCES `pops` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `pengajuan_barang`
--

LOCK TABLES `pengajuan_barang` WRITE;
/*!40000 ALTER TABLE `pengajuan_barang` DISABLE KEYS */;
/*!40000 ALTER TABLE `pengajuan_barang` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `pengajuan_barang_items`
--

DROP TABLE IF EXISTS `pengajuan_barang_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pengajuan_barang_items` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `pengajuan_barang_id` bigint unsigned NOT NULL,
  `nama_barang` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `spesifikasi` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `jumlah` decimal(12,2) NOT NULL,
  `satuan` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `keterangan_link` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `urutan` int unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `pengajuan_barang_items_pengajuan_barang_id_foreign` (`pengajuan_barang_id`),
  CONSTRAINT `pengajuan_barang_items_pengajuan_barang_id_foreign` FOREIGN KEY (`pengajuan_barang_id`) REFERENCES `pengajuan_barang` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `pengajuan_barang_items`
--

LOCK TABLES `pengajuan_barang_items` WRITE;
/*!40000 ALTER TABLE `pengajuan_barang_items` DISABLE KEYS */;
/*!40000 ALTER TABLE `pengajuan_barang_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `period_closings`
--

DROP TABLE IF EXISTS `period_closings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `period_closings` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `period` char(7) COLLATE utf8mb4_unicode_ci NOT NULL,
  `pop_id` bigint unsigned NOT NULL,
  `figures` json NOT NULL,
  `closed_by` bigint unsigned DEFAULT NULL,
  `closed_at` timestamp NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `period_closings_period_pop_unique` (`period`,`pop_id`),
  KEY `period_closings_pop_id_foreign` (`pop_id`),
  KEY `period_closings_closed_by_foreign` (`closed_by`),
  CONSTRAINT `period_closings_closed_by_foreign` FOREIGN KEY (`closed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `period_closings_pop_id_foreign` FOREIGN KEY (`pop_id`) REFERENCES `pops` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `period_closings`
--

LOCK TABLES `period_closings` WRITE;
/*!40000 ALTER TABLE `period_closings` DISABLE KEYS */;
/*!40000 ALTER TABLE `period_closings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `permissions`
--

DROP TABLE IF EXISTS `permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `permissions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `module` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `feature_id` bigint unsigned DEFAULT NULL,
  `action_id` bigint unsigned DEFAULT NULL,
  `code` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `permissions_name_unique` (`name`),
  UNIQUE KEY `permissions_feature_id_action_id_unique` (`feature_id`,`action_id`),
  UNIQUE KEY `permissions_code_unique` (`code`),
  KEY `permissions_action_id_foreign` (`action_id`),
  CONSTRAINT `permissions_action_id_foreign` FOREIGN KEY (`action_id`) REFERENCES `actions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `permissions_feature_id_foreign` FOREIGN KEY (`feature_id`) REFERENCES `features` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `permissions`
--

LOCK TABLES `permissions` WRITE;
/*!40000 ALTER TABLE `permissions` DISABLE KEYS */;
INSERT INTO `permissions` VALUES (1,'Lihat Semua Task',NULL,NULL,'2026-11-26 15:49:03','2026-11-26 15:49:03',36,NULL,'task.view.all'),(2,'Pencarian Pelanggan & Cek Konflik',NULL,NULL,'2026-11-26 15:49:03','2026-11-26 15:49:03',36,NULL,'task.lookup'),(3,'Mengubah Detail & Jadwal Tugas',NULL,NULL,'2026-11-26 15:49:03','2026-11-26 15:49:03',36,NULL,'task.manage'),(4,'Ubah Kategori Task',NULL,NULL,'2026-11-26 15:49:03','2026-11-26 15:49:03',36,NULL,'task.edit.type'),(5,'Batalkan Task',NULL,NULL,'2026-11-26 15:49:03','2026-11-26 15:49:03',36,NULL,'task.cancel'),(6,'Assign Tim',NULL,NULL,'2026-11-26 15:49:03','2026-11-26 15:49:03',36,NULL,'task.assign.team'),(7,'Override Konflik',NULL,NULL,'2026-11-26 15:49:03','2026-11-26 15:49:03',36,NULL,'task.conflict.override'),(8,'Tolak Task',NULL,NULL,'2026-11-26 15:49:03','2026-11-26 15:49:03',36,NULL,'task.reject'),(9,'Setujui Task',NULL,NULL,'2026-11-26 15:49:03','2026-11-26 15:49:03',36,NULL,'task.approve'),(10,'Lihat Task Sendiri',NULL,NULL,'2026-11-26 15:49:03','2026-11-26 15:49:03',37,NULL,'task.view.own'),(11,'Menjalankan & Melaporkan Tugas Lapangan (Teknisi)',NULL,NULL,'2026-11-26 15:49:03','2026-11-26 15:49:03',37,NULL,'task.execute');
/*!40000 ALTER TABLE `permissions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `persons`
--

DROP TABLE IF EXISTS `persons`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `persons` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `uuid` char(36) COLLATE utf8mb4_unicode_ci NOT NULL,
  `legacy_key` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `merged_into` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `persons_uuid_unique` (`uuid`),
  UNIQUE KEY `persons_legacy_key_unique` (`legacy_key`),
  KEY `persons_merged_into_foreign` (`merged_into`),
  CONSTRAINT `persons_merged_into_foreign` FOREIGN KEY (`merged_into`) REFERENCES `persons` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `persons`
--

LOCK TABLES `persons` WRITE;
/*!40000 ALTER TABLE `persons` DISABLE KEYS */;
/*!40000 ALTER TABLE `persons` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `pop_sequences`
--

DROP TABLE IF EXISTS `pop_sequences`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pop_sequences` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `pop_id` bigint unsigned NOT NULL,
  `sequence_type` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `current_number` bigint unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `pop_sequences_pop_id_sequence_type_unique` (`pop_id`,`sequence_type`),
  CONSTRAINT `pop_sequences_pop_id_foreign` FOREIGN KEY (`pop_id`) REFERENCES `pops` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `pop_sequences`
--

LOCK TABLES `pop_sequences` WRITE;
/*!40000 ALTER TABLE `pop_sequences` DISABLE KEYS */;
/*!40000 ALTER TABLE `pop_sequences` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `pops`
--

DROP TABLE IF EXISTS `pops`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pops` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `pop_code` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `registration_prefix` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cid_prefix` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `parent_id` bigint unsigned DEFAULT NULL,
  `uplink_node_id` bigint unsigned DEFAULT NULL,
  `address` text COLLATE utf8mb4_unicode_ci,
  `village` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `district` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `city` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `latitude` decimal(10,7) DEFAULT NULL,
  `longitude` decimal(10,7) DEFAULT NULL,
  `pic_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `pic_phone` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `pops_code_unique` (`code`),
  UNIQUE KEY `pops_pop_code_unique` (`pop_code`),
  KEY `pops_parent_id_foreign` (`parent_id`),
  KEY `pops_uplink_node_id_foreign` (`uplink_node_id`),
  CONSTRAINT `pops_parent_id_foreign` FOREIGN KEY (`parent_id`) REFERENCES `pops` (`id`) ON DELETE SET NULL,
  CONSTRAINT `pops_uplink_node_id_foreign` FOREIGN KEY (`uplink_node_id`) REFERENCES `network_nodes` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `pops`
--

LOCK TABLES `pops` WRITE;
/*!40000 ALTER TABLE `pops` DISABLE KEYS */;
/*!40000 ALTER TABLE `pops` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `push_deliveries`
--

DROP TABLE IF EXISTS `push_deliveries`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `push_deliveries` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `notifiable_type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `notifiable_id` bigint unsigned NOT NULL,
  `notification_class` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'sent',
  `sent_at` timestamp NOT NULL,
  `delivered_at` timestamp NULL DEFAULT NULL,
  `escalated_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `push_deliveries_notifiable_type_notifiable_id_index` (`notifiable_type`,`notifiable_id`),
  KEY `push_deliveries_sent_at_index` (`sent_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `push_deliveries`
--

LOCK TABLES `push_deliveries` WRITE;
/*!40000 ALTER TABLE `push_deliveries` DISABLE KEYS */;
/*!40000 ALTER TABLE `push_deliveries` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `push_subscriptions`
--

DROP TABLE IF EXISTS `push_subscriptions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `push_subscriptions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `subscribable_type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `subscribable_id` bigint unsigned NOT NULL,
  `endpoint` varchar(1024) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL,
  `public_key` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `auth_token` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `content_encoding` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `device_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_agent` varchar(512) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `push_subscriptions_endpoint_unique` (`endpoint`),
  KEY `push_subscriptions_subscribable_morph_idx` (`subscribable_type`,`subscribable_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `push_subscriptions`
--

LOCK TABLES `push_subscriptions` WRITE;
/*!40000 ALTER TABLE `push_subscriptions` DISABLE KEYS */;
/*!40000 ALTER TABLE `push_subscriptions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `qr_scan_logs`
--

DROP TABLE IF EXISTS `qr_scan_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `qr_scan_logs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `customer_qr_token_id` bigint unsigned DEFAULT NULL,
  `customer_id` bigint unsigned DEFAULT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `purpose` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `result` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `reason` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `latitude` decimal(10,7) DEFAULT NULL,
  `longitude` decimal(10,7) DEFAULT NULL,
  `accuracy_meters` int unsigned DEFAULT NULL,
  `distance_meters` int unsigned DEFAULT NULL,
  `task_id` bigint unsigned DEFAULT NULL,
  `ticket_id` bigint unsigned DEFAULT NULL,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_agent` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `scanned_at` timestamp NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `qr_scan_logs_customer_qr_token_id_foreign` (`customer_qr_token_id`),
  KEY `qr_scan_logs_task_id_foreign` (`task_id`),
  KEY `qr_scan_logs_ticket_id_foreign` (`ticket_id`),
  KEY `qr_scan_logs_customer_id_scanned_at_index` (`customer_id`,`scanned_at`),
  KEY `qr_scan_logs_user_id_scanned_at_index` (`user_id`,`scanned_at`),
  KEY `qr_scan_logs_result_scanned_at_index` (`result`,`scanned_at`),
  CONSTRAINT `qr_scan_logs_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE SET NULL,
  CONSTRAINT `qr_scan_logs_customer_qr_token_id_foreign` FOREIGN KEY (`customer_qr_token_id`) REFERENCES `customer_qr_tokens` (`id`) ON DELETE SET NULL,
  CONSTRAINT `qr_scan_logs_task_id_foreign` FOREIGN KEY (`task_id`) REFERENCES `tasks` (`id`) ON DELETE SET NULL,
  CONSTRAINT `qr_scan_logs_ticket_id_foreign` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE SET NULL,
  CONSTRAINT `qr_scan_logs_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `qr_scan_logs`
--

LOCK TABLES `qr_scan_logs` WRITE;
/*!40000 ALTER TABLE `qr_scan_logs` DISABLE KEYS */;
/*!40000 ALTER TABLE `qr_scan_logs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `restricted_packages`
--

DROP TABLE IF EXISTS `restricted_packages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `restricted_packages` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `package_id` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `restricted_packages_package_id_unique` (`package_id`),
  CONSTRAINT `restricted_packages_package_id_foreign` FOREIGN KEY (`package_id`) REFERENCES `internet_packages` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `restricted_packages`
--

LOCK TABLES `restricted_packages` WRITE;
/*!40000 ALTER TABLE `restricted_packages` DISABLE KEYS */;
/*!40000 ALTER TABLE `restricted_packages` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `revenue_categories`
--

DROP TABLE IF EXISTS `revenue_categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `revenue_categories` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_system` tinyint(1) NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `sort_order` int unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `revenue_categories_code_unique` (`code`),
  KEY `revenue_categories_is_active_sort_order_index` (`is_active`,`sort_order`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `revenue_categories`
--

LOCK TABLES `revenue_categories` WRITE;
/*!40000 ALTER TABLE `revenue_categories` DISABLE KEYS */;
INSERT INTO `revenue_categories` VALUES (1,'jasa_layanan_internet','Jasa Layanan Internet','Langganan internet bulanan & prorata.',1,1,10,'2026-11-26 15:50:18','2026-11-26 15:50:18'),(2,'jasa_instalasi','Jasa Instalasi','Biaya aktivasi / registrasi pemasangan baru.',1,1,20,'2026-11-26 15:50:18','2026-11-26 15:50:18'),(3,'jasa_perbaikan','Jasa Perbaikan','Tambah kabel, pindah lokasi, dan pekerjaan lapangan berbayar lain.',1,1,30,'2026-11-26 15:50:18','2026-11-26 15:50:18'),(4,'lainnya','Lainnya','Pendapatan di luar tiga kategori di atas — nama kategorinya diketik saat membuat tagihan.',1,1,40,'2026-11-26 15:50:18','2026-11-26 15:50:18');
/*!40000 ALTER TABLE `revenue_categories` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `revenue_subcategories`
--

DROP TABLE IF EXISTS `revenue_subcategories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `revenue_subcategories` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `revenue_category_id` bigint unsigned NOT NULL,
  `code` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `default_amount` decimal(12,2) DEFAULT NULL,
  `is_system` tinyint(1) NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `sort_order` int unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `revenue_subcategories_code_unique` (`code`),
  KEY `revenue_subcat_cat_active_sort_idx` (`revenue_category_id`,`is_active`,`sort_order`),
  CONSTRAINT `revenue_subcategories_revenue_category_id_foreign` FOREIGN KEY (`revenue_category_id`) REFERENCES `revenue_categories` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `revenue_subcategories`
--

LOCK TABLES `revenue_subcategories` WRITE;
/*!40000 ALTER TABLE `revenue_subcategories` DISABLE KEYS */;
INSERT INTO `revenue_subcategories` VALUES (1,1,'langganan_bulanan','Langganan Bulanan',NULL,1,1,10,'2026-11-26 15:50:18','2026-11-26 15:50:18'),(2,1,'prorata','Prorata',NULL,1,1,20,'2026-11-26 15:50:18','2026-11-26 15:50:18'),(3,2,'biaya_aktivasi','Biaya Aktivasi / Registrasi',NULL,1,1,30,'2026-11-26 15:50:18','2026-11-26 15:50:18'),(4,3,'tambah_kabel','Tambah Kabel',NULL,0,1,40,'2026-11-26 15:50:18','2026-11-26 15:50:18'),(5,3,'pindah_lokasi','Pindah Lokasi',NULL,0,1,50,'2026-11-26 15:50:18','2026-11-26 15:50:18'),(6,3,'tambah_tiang','Tambah Tiang',NULL,0,1,60,'2026-11-26 15:50:18','2026-11-26 15:50:18'),(7,3,'jual_modem','Jual Modem',NULL,0,1,70,'2026-11-26 15:51:05','2026-11-26 15:51:05');
/*!40000 ALTER TABLE `revenue_subcategories` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `role_permissions`
--

DROP TABLE IF EXISTS `role_permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `role_permissions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `role_id` bigint unsigned NOT NULL,
  `permission_id` bigint unsigned NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `role_permissions_role_id_permission_id_unique` (`role_id`,`permission_id`),
  KEY `role_permissions_permission_id_foreign` (`permission_id`),
  CONSTRAINT `role_permissions_permission_id_foreign` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `role_permissions_role_id_foreign` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `role_permissions`
--

LOCK TABLES `role_permissions` WRITE;
/*!40000 ALTER TABLE `role_permissions` DISABLE KEYS */;
/*!40000 ALTER TABLE `role_permissions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `role_workflow_transition`
--

DROP TABLE IF EXISTS `role_workflow_transition`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `role_workflow_transition` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `role_id` bigint unsigned NOT NULL,
  `workflow_transition_permission_id` bigint unsigned NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `role_workflow_transition_role_id_foreign` (`role_id`),
  CONSTRAINT `role_workflow_transition_role_id_foreign` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `role_workflow_transition`
--

LOCK TABLES `role_workflow_transition` WRITE;
/*!40000 ALTER TABLE `role_workflow_transition` DISABLE KEYS */;
/*!40000 ALTER TABLE `role_workflow_transition` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `roles`
--

DROP TABLE IF EXISTS `roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `roles` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `guard_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'web',
  `description` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_system` tinyint(1) NOT NULL DEFAULT '0',
  `is_package_restricted` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `roles_name_unique` (`name`),
  UNIQUE KEY `roles_code_unique` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `roles`
--

LOCK TABLES `roles` WRITE;
/*!40000 ALTER TABLE `roles` DISABLE KEYS */;
/*!40000 ALTER TABLE `roles` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `sessions`
--

DROP TABLE IF EXISTS `sessions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `sessions` (
  `id` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_agent` text COLLATE utf8mb4_unicode_ci,
  `payload` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `last_activity` int NOT NULL,
  PRIMARY KEY (`id`),
  KEY `sessions_user_id_index` (`user_id`),
  KEY `sessions_last_activity_index` (`last_activity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `sessions`
--

LOCK TABLES `sessions` WRITE;
/*!40000 ALTER TABLE `sessions` DISABLE KEYS */;
/*!40000 ALTER TABLE `sessions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `staff_portal_tokens`
--

DROP TABLE IF EXISTS `staff_portal_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `staff_portal_tokens` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `customer_id` bigint unsigned NOT NULL,
  `purpose` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `token_hash` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `expires_at` timestamp NOT NULL,
  `consumed_at` timestamp NULL DEFAULT NULL,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `staff_portal_tokens_user_id_foreign` (`user_id`),
  KEY `staff_portal_tokens_customer_id_foreign` (`customer_id`),
  KEY `staff_portal_tokens_lookup_idx` (`token_hash`,`consumed_at`,`expires_at`),
  KEY `staff_portal_tokens_token_hash_index` (`token_hash`),
  CONSTRAINT `staff_portal_tokens_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `staff_portal_tokens_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `staff_portal_tokens`
--

LOCK TABLES `staff_portal_tokens` WRITE;
/*!40000 ALTER TABLE `staff_portal_tokens` DISABLE KEYS */;
/*!40000 ALTER TABLE `staff_portal_tokens` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `stock_request_items`
--

DROP TABLE IF EXISTS `stock_request_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `stock_request_items` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `stock_request_id` bigint unsigned NOT NULL,
  `item_id` bigint unsigned NOT NULL,
  `qty_requested` decimal(12,2) NOT NULL,
  `qty_fulfilled` decimal(12,2) NOT NULL DEFAULT '0.00',
  `lot_no` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `stock_request_items_stock_request_id_foreign` (`stock_request_id`),
  KEY `stock_request_items_item_id_foreign` (`item_id`),
  CONSTRAINT `stock_request_items_item_id_foreign` FOREIGN KEY (`item_id`) REFERENCES `items` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `stock_request_items_stock_request_id_foreign` FOREIGN KEY (`stock_request_id`) REFERENCES `stock_requests` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `stock_request_items`
--

LOCK TABLES `stock_request_items` WRITE;
/*!40000 ALTER TABLE `stock_request_items` DISABLE KEYS */;
/*!40000 ALTER TABLE `stock_request_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `stock_requests`
--

DROP TABLE IF EXISTS `stock_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `stock_requests` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `reference_number` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `cabang_pop_id` bigint unsigned NOT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `notes` text COLLATE utf8mb4_unicode_ci,
  `requested_by` bigint unsigned NOT NULL,
  `decided_by` bigint unsigned DEFAULT NULL,
  `decided_at` timestamp NULL DEFAULT NULL,
  `decision_notes` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `request_kind` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'operational',
  `inventory_transfer_id` bigint unsigned DEFAULT NULL,
  `request_key` char(36) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `stock_requests_reference_number_unique` (`reference_number`),
  UNIQUE KEY `stock_requests_inventory_transfer_id_unique` (`inventory_transfer_id`),
  UNIQUE KEY `stock_requests_request_key_unique` (`request_key`),
  KEY `stock_requests_requested_by_foreign` (`requested_by`),
  KEY `stock_requests_decided_by_foreign` (`decided_by`),
  KEY `stock_requests_status_index` (`status`),
  KEY `stock_requests_cabang_pop_id_index` (`cabang_pop_id`),
  KEY `stock_requests_request_kind_index` (`request_kind`),
  CONSTRAINT `stock_requests_cabang_pop_id_foreign` FOREIGN KEY (`cabang_pop_id`) REFERENCES `pops` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `stock_requests_decided_by_foreign` FOREIGN KEY (`decided_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `stock_requests_inventory_transfer_id_foreign` FOREIGN KEY (`inventory_transfer_id`) REFERENCES `inventory_transfers` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `stock_requests_requested_by_foreign` FOREIGN KEY (`requested_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `stock_requests`
--

LOCK TABLES `stock_requests` WRITE;
/*!40000 ALTER TABLE `stock_requests` DISABLE KEYS */;
/*!40000 ALTER TABLE `stock_requests` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `subscription_statuses`
--

DROP TABLE IF EXISTS `subscription_statuses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `subscription_statuses` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `workflow_order` tinyint unsigned NOT NULL,
  `badge_color` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'slate',
  `description` text COLLATE utf8mb4_unicode_ci,
  `is_terminal` tinyint(1) NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `subscription_statuses_code_unique` (`code`),
  UNIQUE KEY `subscription_statuses_workflow_order_unique` (`workflow_order`),
  KEY `subscription_statuses_is_active_workflow_order_index` (`is_active`,`workflow_order`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `subscription_statuses`
--

LOCK TABLES `subscription_statuses` WRITE;
/*!40000 ALTER TABLE `subscription_statuses` DISABLE KEYS */;
INSERT INTO `subscription_statuses` VALUES (1,'survey_in_progress','Proses Survey',3,'indigo','Countdown survey berjalan (Proses Survey).',0,1,'2026-11-26 15:48:35','2026-11-26 15:48:35'),(2,'waiting_acc','Menunggu ACC',5,'orange','Menunggu ACC / Verifikasi Admin setelah survey selesai.',0,1,'2026-11-26 15:48:35','2026-11-26 15:48:35'),(3,'installation_in_progress','Mulai Pasang',7,'indigo','Countdown pemasangan berjalan (Mulai Pasang).',0,1,'2026-11-26 15:48:35','2026-11-26 15:48:35'),(4,'verification_admin','Verifikasi Admin',9,'amber','Menunggu admin isi tagihan & verifikasi akhir sebelum aktif.',0,1,'2026-11-26 15:48:35','2026-11-26 15:48:35');
/*!40000 ALTER TABLE `subscription_statuses` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `task_billing_items`
--

DROP TABLE IF EXISTS `task_billing_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `task_billing_items` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `task_id` bigint unsigned NOT NULL,
  `invoice_id` bigint unsigned NOT NULL,
  `name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `amount` decimal(12,2) NOT NULL,
  `inventory_serial_sale_id` bigint unsigned DEFAULT NULL,
  `created_by` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `task_billing_items_task_id_foreign` (`task_id`),
  KEY `task_billing_items_invoice_id_foreign` (`invoice_id`),
  KEY `task_billing_items_inventory_serial_sale_id_foreign` (`inventory_serial_sale_id`),
  KEY `task_billing_items_created_by_foreign` (`created_by`),
  CONSTRAINT `task_billing_items_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `task_billing_items_inventory_serial_sale_id_foreign` FOREIGN KEY (`inventory_serial_sale_id`) REFERENCES `inventory_serial_sales` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `task_billing_items_invoice_id_foreign` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `task_billing_items_task_id_foreign` FOREIGN KEY (`task_id`) REFERENCES `tasks` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `task_billing_items`
--

LOCK TABLES `task_billing_items` WRITE;
/*!40000 ALTER TABLE `task_billing_items` DISABLE KEYS */;
/*!40000 ALTER TABLE `task_billing_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `task_checklist_templates`
--

DROP TABLE IF EXISTS `task_checklist_templates`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `task_checklist_templates` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `task_type` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'survey|pemasangan|maintenance|ambil_modem|relokasi',
  `item` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Nama item checklist',
  `is_required` tinyint(1) NOT NULL DEFAULT '1' COMMENT 'Wajib dicentang sebelum task bisa Selesai',
  `sort_order` smallint unsigned NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `task_checklist_templates_task_type_index` (`task_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `task_checklist_templates`
--

LOCK TABLES `task_checklist_templates` WRITE;
/*!40000 ALTER TABLE `task_checklist_templates` DISABLE KEYS */;
/*!40000 ALTER TABLE `task_checklist_templates` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `task_checklists`
--

DROP TABLE IF EXISTS `task_checklists`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `task_checklists` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `task_id` bigint unsigned NOT NULL,
  `template_id` bigint unsigned DEFAULT NULL,
  `item` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Salinan nama item dari template saat task dibuat',
  `is_required` tinyint(1) NOT NULL DEFAULT '1',
  `is_checked` tinyint(1) NOT NULL DEFAULT '0',
  `checked_by` bigint unsigned DEFAULT NULL,
  `checked_at` timestamp NULL DEFAULT NULL,
  `sort_order` smallint unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `task_checklists_template_id_foreign` (`template_id`),
  KEY `task_checklists_checked_by_foreign` (`checked_by`),
  KEY `task_checklists_task_id_index` (`task_id`),
  CONSTRAINT `task_checklists_checked_by_foreign` FOREIGN KEY (`checked_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `task_checklists_task_id_foreign` FOREIGN KEY (`task_id`) REFERENCES `tasks` (`id`) ON DELETE CASCADE,
  CONSTRAINT `task_checklists_template_id_foreign` FOREIGN KEY (`template_id`) REFERENCES `task_checklist_templates` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `task_checklists`
--

LOCK TABLES `task_checklists` WRITE;
/*!40000 ALTER TABLE `task_checklists` DISABLE KEYS */;
/*!40000 ALTER TABLE `task_checklists` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `task_creq_details`
--

DROP TABLE IF EXISTS `task_creq_details`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `task_creq_details` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `task_id` bigint unsigned NOT NULL,
  `category` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `category_custom_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `target_pop_id` bigint unsigned DEFAULT NULL,
  `tikor_lama_lat` decimal(10,7) DEFAULT NULL,
  `tikor_lama_lng` decimal(10,7) DEFAULT NULL,
  `tikor_baru_lat` decimal(10,7) DEFAULT NULL,
  `tikor_baru_lng` decimal(10,7) DEFAULT NULL,
  `is_billable` tinyint(1) NOT NULL DEFAULT '0',
  `billing_note` text COLLATE utf8mb4_unicode_ci,
  `verification_status` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `verified_by` bigint unsigned DEFAULT NULL,
  `verified_at` timestamp NULL DEFAULT NULL,
  `rejection_reason` text COLLATE utf8mb4_unicode_ci,
  `invoice_id` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `task_creq_details_task_id_unique` (`task_id`),
  KEY `task_creq_details_verified_by_foreign` (`verified_by`),
  KEY `task_creq_details_invoice_id_foreign` (`invoice_id`),
  KEY `task_creq_details_target_pop_id_foreign` (`target_pop_id`),
  CONSTRAINT `task_creq_details_invoice_id_foreign` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE SET NULL,
  CONSTRAINT `task_creq_details_target_pop_id_foreign` FOREIGN KEY (`target_pop_id`) REFERENCES `pops` (`id`) ON DELETE SET NULL,
  CONSTRAINT `task_creq_details_task_id_foreign` FOREIGN KEY (`task_id`) REFERENCES `tasks` (`id`) ON DELETE CASCADE,
  CONSTRAINT `task_creq_details_verified_by_foreign` FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `task_creq_details`
--

LOCK TABLES `task_creq_details` WRITE;
/*!40000 ALTER TABLE `task_creq_details` DISABLE KEYS */;
/*!40000 ALTER TABLE `task_creq_details` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `task_device_retrievals`
--

DROP TABLE IF EXISTS `task_device_retrievals`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `task_device_retrievals` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `task_id` bigint unsigned NOT NULL,
  `outcome` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `condition_photo` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `accessories` json DEFAULT NULL,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `review_status` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reviewed_by` bigint unsigned DEFAULT NULL,
  `reviewed_at` timestamp NULL DEFAULT NULL,
  `review_note` text COLLATE utf8mb4_unicode_ci,
  `photo_purged_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `task_device_retrievals_task_id_unique` (`task_id`),
  KEY `task_device_retrievals_reviewed_by_foreign` (`reviewed_by`),
  KEY `task_device_retrievals_review_status_reviewed_at_index` (`review_status`,`reviewed_at`),
  CONSTRAINT `task_device_retrievals_reviewed_by_foreign` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `task_device_retrievals_task_id_foreign` FOREIGN KEY (`task_id`) REFERENCES `tasks` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `task_device_retrievals`
--

LOCK TABLES `task_device_retrievals` WRITE;
/*!40000 ALTER TABLE `task_device_retrievals` DISABLE KEYS */;
/*!40000 ALTER TABLE `task_device_retrievals` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `task_infrastructure_action_transactions`
--

DROP TABLE IF EXISTS `task_infrastructure_action_transactions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `task_infrastructure_action_transactions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `task_infrastructure_action_id` bigint unsigned NOT NULL,
  `inventory_transaction_id` bigint unsigned NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `tiat_inv_trans_id_unique` (`inventory_transaction_id`),
  KEY `tiat_action_id_foreign` (`task_infrastructure_action_id`),
  CONSTRAINT `tiat_action_id_foreign` FOREIGN KEY (`task_infrastructure_action_id`) REFERENCES `task_infrastructure_actions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `tiat_inv_trans_id_foreign` FOREIGN KEY (`inventory_transaction_id`) REFERENCES `inventory_transactions` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `task_infrastructure_action_transactions`
--

LOCK TABLES `task_infrastructure_action_transactions` WRITE;
/*!40000 ALTER TABLE `task_infrastructure_action_transactions` DISABLE KEYS */;
/*!40000 ALTER TABLE `task_infrastructure_action_transactions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `task_infrastructure_actions`
--

DROP TABLE IF EXISTS `task_infrastructure_actions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `task_infrastructure_actions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `task_id` bigint unsigned NOT NULL,
  `fop_task_id` bigint unsigned NOT NULL,
  `action_key` char(36) COLLATE utf8mb4_unicode_ci NOT NULL,
  `action_type` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `network_node_id` bigint unsigned DEFAULT NULL,
  `device_network_node_id` bigint unsigned DEFAULT NULL,
  `work_pop_id` bigint unsigned DEFAULT NULL,
  `work_infrastructure_slot_id` bigint unsigned DEFAULT NULL,
  `work_infrastructure_port_id` bigint unsigned DEFAULT NULL,
  `work_latitude` decimal(10,7) DEFAULT NULL,
  `work_longitude` decimal(10,7) DEFAULT NULL,
  `work_location_snapshot` json DEFAULT NULL,
  `mutation_hash` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `mutation` json NOT NULL,
  `scope_snapshot` json DEFAULT NULL,
  `result_note` text COLLATE utf8mb4_unicode_ci,
  `performed_by` bigint unsigned NOT NULL,
  `performed_at` timestamp NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `end_from_pop_id` bigint unsigned DEFAULT NULL,
  `end_from_network_node_id` bigint unsigned DEFAULT NULL,
  `end_from_infrastructure_port_id` bigint unsigned DEFAULT NULL,
  `end_to_pop_id` bigint unsigned DEFAULT NULL,
  `end_to_network_node_id` bigint unsigned DEFAULT NULL,
  `end_to_infrastructure_port_id` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `task_infrastructure_actions_task_id_action_key_unique` (`task_id`,`action_key`),
  KEY `task_infrastructure_actions_fop_task_id_foreign` (`fop_task_id`),
  KEY `task_infrastructure_actions_network_node_id_foreign` (`network_node_id`),
  KEY `task_infrastructure_actions_performed_by_foreign` (`performed_by`),
  KEY `task_infrastructure_actions_work_pop_id_foreign` (`work_pop_id`),
  KEY `task_infrastructure_actions_end_from_pop_id_foreign` (`end_from_pop_id`),
  KEY `task_infrastructure_actions_end_from_network_node_id_foreign` (`end_from_network_node_id`),
  KEY `task_infrastructure_actions_end_to_pop_id_foreign` (`end_to_pop_id`),
  KEY `task_infrastructure_actions_end_to_network_node_id_foreign` (`end_to_network_node_id`),
  KEY `task_infrastructure_actions_device_network_node_id_foreign` (`device_network_node_id`),
  KEY `task_infrastructure_actions_work_infrastructure_slot_id_foreign` (`work_infrastructure_slot_id`),
  KEY `task_infrastructure_actions_work_infrastructure_port_id_foreign` (`work_infrastructure_port_id`),
  KEY `tia_end_from_port_foreign` (`end_from_infrastructure_port_id`),
  KEY `tia_end_to_port_foreign` (`end_to_infrastructure_port_id`),
  CONSTRAINT `task_infrastructure_actions_device_network_node_id_foreign` FOREIGN KEY (`device_network_node_id`) REFERENCES `network_nodes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `task_infrastructure_actions_end_from_network_node_id_foreign` FOREIGN KEY (`end_from_network_node_id`) REFERENCES `network_nodes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `task_infrastructure_actions_end_from_pop_id_foreign` FOREIGN KEY (`end_from_pop_id`) REFERENCES `pops` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `task_infrastructure_actions_end_to_network_node_id_foreign` FOREIGN KEY (`end_to_network_node_id`) REFERENCES `network_nodes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `task_infrastructure_actions_end_to_pop_id_foreign` FOREIGN KEY (`end_to_pop_id`) REFERENCES `pops` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `task_infrastructure_actions_fop_task_id_foreign` FOREIGN KEY (`fop_task_id`) REFERENCES `fop_tasks` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `task_infrastructure_actions_network_node_id_foreign` FOREIGN KEY (`network_node_id`) REFERENCES `network_nodes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `task_infrastructure_actions_performed_by_foreign` FOREIGN KEY (`performed_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `task_infrastructure_actions_task_id_foreign` FOREIGN KEY (`task_id`) REFERENCES `tasks` (`id`) ON DELETE CASCADE,
  CONSTRAINT `task_infrastructure_actions_work_infrastructure_port_id_foreign` FOREIGN KEY (`work_infrastructure_port_id`) REFERENCES `network_nodes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `task_infrastructure_actions_work_infrastructure_slot_id_foreign` FOREIGN KEY (`work_infrastructure_slot_id`) REFERENCES `network_nodes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `task_infrastructure_actions_work_pop_id_foreign` FOREIGN KEY (`work_pop_id`) REFERENCES `pops` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `tia_end_from_port_foreign` FOREIGN KEY (`end_from_infrastructure_port_id`) REFERENCES `network_nodes` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `tia_end_to_port_foreign` FOREIGN KEY (`end_to_infrastructure_port_id`) REFERENCES `network_nodes` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `task_infrastructure_actions`
--

LOCK TABLES `task_infrastructure_actions` WRITE;
/*!40000 ALTER TABLE `task_infrastructure_actions` DISABLE KEYS */;
/*!40000 ALTER TABLE `task_infrastructure_actions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `task_maintenance_billing_details`
--

DROP TABLE IF EXISTS `task_maintenance_billing_details`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `task_maintenance_billing_details` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `task_id` bigint unsigned NOT NULL,
  `is_billable` tinyint(1) NOT NULL DEFAULT '0',
  `billing_note` text COLLATE utf8mb4_unicode_ci,
  `verification_status` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `verified_by` bigint unsigned DEFAULT NULL,
  `verified_at` timestamp NULL DEFAULT NULL,
  `rejection_reason` text COLLATE utf8mb4_unicode_ci,
  `invoice_id` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `task_maintenance_billing_details_task_id_unique` (`task_id`),
  KEY `task_maintenance_billing_details_verified_by_foreign` (`verified_by`),
  KEY `task_maintenance_billing_details_invoice_id_foreign` (`invoice_id`),
  CONSTRAINT `task_maintenance_billing_details_invoice_id_foreign` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE SET NULL,
  CONSTRAINT `task_maintenance_billing_details_task_id_foreign` FOREIGN KEY (`task_id`) REFERENCES `tasks` (`id`) ON DELETE CASCADE,
  CONSTRAINT `task_maintenance_billing_details_verified_by_foreign` FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `task_maintenance_billing_details`
--

LOCK TABLES `task_maintenance_billing_details` WRITE;
/*!40000 ALTER TABLE `task_maintenance_billing_details` DISABLE KEYS */;
/*!40000 ALTER TABLE `task_maintenance_billing_details` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `task_maintenances`
--

DROP TABLE IF EXISTS `task_maintenances`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `task_maintenances` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `task_id` bigint unsigned NOT NULL,
  `kendala_teknis` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `kabel` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `modem` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `patchcord` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sleeve` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `lainnya` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `opm_photo` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `speedtest_photo` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `task_maintenances_task_id_foreign` (`task_id`),
  CONSTRAINT `task_maintenances_task_id_foreign` FOREIGN KEY (`task_id`) REFERENCES `tasks` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `task_maintenances`
--

LOCK TABLES `task_maintenances` WRITE;
/*!40000 ALTER TABLE `task_maintenances` DISABLE KEYS */;
/*!40000 ALTER TABLE `task_maintenances` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `task_materials`
--

DROP TABLE IF EXISTS `task_materials`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `task_materials` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `fop_task_id` bigint unsigned NOT NULL,
  `customer_id` bigint unsigned DEFAULT NULL,
  `kind` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `item_id` bigint unsigned DEFAULT NULL,
  `lot_no` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `source_custody_id` bigint unsigned DEFAULT NULL,
  `item_type` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `item_category_id` bigint unsigned DEFAULT NULL,
  `item_name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `qty` decimal(10,2) NOT NULL,
  `unit` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `unit_price_snapshot` decimal(12,2) DEFAULT NULL,
  `note` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `recorded_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `task_materials_customer_id_foreign` (`customer_id`),
  KEY `task_materials_item_id_foreign` (`item_id`),
  KEY `task_materials_recorded_by_foreign` (`recorded_by`),
  KEY `task_materials_fop_task_id_kind_index` (`fop_task_id`,`kind`),
  KEY `task_materials_item_category_id_foreign` (`item_category_id`),
  KEY `task_materials_source_custody_id_foreign` (`source_custody_id`),
  CONSTRAINT `task_materials_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE SET NULL,
  CONSTRAINT `task_materials_fop_task_id_foreign` FOREIGN KEY (`fop_task_id`) REFERENCES `fop_tasks` (`id`) ON DELETE CASCADE,
  CONSTRAINT `task_materials_item_category_id_foreign` FOREIGN KEY (`item_category_id`) REFERENCES `item_categories` (`id`) ON DELETE SET NULL,
  CONSTRAINT `task_materials_item_id_foreign` FOREIGN KEY (`item_id`) REFERENCES `items` (`id`) ON DELETE SET NULL,
  CONSTRAINT `task_materials_recorded_by_foreign` FOREIGN KEY (`recorded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `task_materials_source_custody_id_foreign` FOREIGN KEY (`source_custody_id`) REFERENCES `technician_custody` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `task_materials`
--

LOCK TABLES `task_materials` WRITE;
/*!40000 ALTER TABLE `task_materials` DISABLE KEYS */;
/*!40000 ALTER TABLE `task_materials` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `task_member_releases`
--

DROP TABLE IF EXISTS `task_member_releases`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `task_member_releases` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `task_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `role_in_task` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reason` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `source` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'reschedule = teknisi, pending = FOP',
  `released_by` bigint unsigned DEFAULT NULL,
  `released_at` timestamp NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `task_member_releases_task_id_foreign` (`task_id`),
  KEY `task_member_releases_released_by_foreign` (`released_by`),
  KEY `task_member_releases_user_id_released_at_index` (`user_id`,`released_at`),
  CONSTRAINT `task_member_releases_released_by_foreign` FOREIGN KEY (`released_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `task_member_releases_task_id_foreign` FOREIGN KEY (`task_id`) REFERENCES `tasks` (`id`) ON DELETE CASCADE,
  CONSTRAINT `task_member_releases_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `task_member_releases`
--

LOCK TABLES `task_member_releases` WRITE;
/*!40000 ALTER TABLE `task_member_releases` DISABLE KEYS */;
/*!40000 ALTER TABLE `task_member_releases` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `task_reports`
--

DROP TABLE IF EXISTS `task_reports`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `task_reports` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `task_id` bigint unsigned NOT NULL,
  `started_at` timestamp NULL DEFAULT NULL,
  `pending_at` timestamp NULL DEFAULT NULL,
  `resumed_at` timestamp NULL DEFAULT NULL,
  `completed_at` timestamp NULL DEFAULT NULL,
  `total_duration_minutes` int unsigned NOT NULL DEFAULT '0',
  `sla_target_minutes` int unsigned DEFAULT NULL,
  `sla_status` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'on_time|over',
  `sla_overrun_minutes` int unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `task_reports_task_id_unique` (`task_id`),
  CONSTRAINT `task_reports_task_id_foreign` FOREIGN KEY (`task_id`) REFERENCES `tasks` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `task_reports`
--

LOCK TABLES `task_reports` WRITE;
/*!40000 ALTER TABLE `task_reports` DISABLE KEYS */;
/*!40000 ALTER TABLE `task_reports` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `task_teams`
--

DROP TABLE IF EXISTS `task_teams`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `task_teams` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `task_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `role_in_task` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'teknisi' COMMENT 'lead|teknisi',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `task_teams_task_id_user_id_unique` (`task_id`,`user_id`),
  KEY `task_teams_user_id_index` (`user_id`),
  CONSTRAINT `task_teams_task_id_foreign` FOREIGN KEY (`task_id`) REFERENCES `tasks` (`id`) ON DELETE CASCADE,
  CONSTRAINT `task_teams_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `task_teams`
--

LOCK TABLES `task_teams` WRITE;
/*!40000 ALTER TABLE `task_teams` DISABLE KEYS */;
/*!40000 ALTER TABLE `task_teams` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `task_work_tools`
--

DROP TABLE IF EXISTS `task_work_tools`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `task_work_tools` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `fop_task_id` bigint unsigned NOT NULL,
  `customer_id` bigint unsigned DEFAULT NULL,
  `work_tool_id` bigint unsigned DEFAULT NULL,
  `tool_name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `note` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `recorded_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `task_work_tools_work_tool_id_foreign` (`work_tool_id`),
  KEY `task_work_tools_recorded_by_foreign` (`recorded_by`),
  KEY `task_work_tools_fop_task_id_index` (`fop_task_id`),
  KEY `task_work_tools_customer_id_index` (`customer_id`),
  CONSTRAINT `task_work_tools_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE SET NULL,
  CONSTRAINT `task_work_tools_fop_task_id_foreign` FOREIGN KEY (`fop_task_id`) REFERENCES `fop_tasks` (`id`) ON DELETE CASCADE,
  CONSTRAINT `task_work_tools_recorded_by_foreign` FOREIGN KEY (`recorded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `task_work_tools_work_tool_id_foreign` FOREIGN KEY (`work_tool_id`) REFERENCES `work_tools` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `task_work_tools`
--

LOCK TABLES `task_work_tools` WRITE;
/*!40000 ALTER TABLE `task_work_tools` DISABLE KEYS */;
/*!40000 ALTER TABLE `task_work_tools` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `tasks`
--

DROP TABLE IF EXISTS `tasks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `tasks` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `task_number` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Nomor task unik, e.g. TASK-2026-001',
  `customer_id` bigint unsigned DEFAULT NULL,
  `pop_id` bigint unsigned NOT NULL,
  `task_type` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'SURVEY|PSB|MTN|DEAC|RELOKASI|C-REQ|O-REQ|INFR REQ',
  `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `status` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft' COMMENT 'draft|terjadwal|in_progress|selesai|dibatalkan|pending',
  `scheduled_at` timestamp NULL DEFAULT NULL COMMENT 'Waktu jadwal task',
  `started_at` timestamp NULL DEFAULT NULL COMMENT 'Waktu mulai actual',
  `started_via` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `started_latitude` decimal(10,7) DEFAULT NULL,
  `started_longitude` decimal(10,7) DEFAULT NULL,
  `started_accuracy_meters` int unsigned DEFAULT NULL,
  `started_distance_meters` int unsigned DEFAULT NULL,
  `work_finished_at` timestamp NULL DEFAULT NULL,
  `completed_at` timestamp NULL DEFAULT NULL COMMENT 'Waktu selesai actual',
  `completed_by` bigint unsigned DEFAULT NULL,
  `cancelled_at` timestamp NULL DEFAULT NULL,
  `cancel_reason` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `pending_reason` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `fop_id` bigint unsigned DEFAULT NULL,
  `sla_minutes` smallint unsigned DEFAULT NULL COMMENT 'SLA dalam menit: survey=120, instalasi=240, maintenance=180',
  `conflict_override` tinyint(1) NOT NULL DEFAULT '0' COMMENT 'Apakah konflik jadwal di-override',
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `reject_reason` varchar(1000) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `fop_review_status` enum('pending','approved','rejected') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  PRIMARY KEY (`id`),
  UNIQUE KEY `tasks_task_number_unique` (`task_number`),
  KEY `tasks_created_by_foreign` (`created_by`),
  KEY `tasks_updated_by_foreign` (`updated_by`),
  KEY `tasks_task_type_index` (`task_type`),
  KEY `tasks_scheduled_at_index` (`scheduled_at`),
  KEY `tasks_fop_id_index` (`fop_id`),
  KEY `tasks_status_scheduled_idx` (`status`,`scheduled_at`),
  KEY `tasks_pop_status_scheduled_idx` (`pop_id`,`status`,`scheduled_at`),
  KEY `tasks_customer_type_idx` (`customer_id`,`task_type`),
  KEY `tasks_type_status_completed_idx` (`task_type`,`status`,`completed_at`),
  KEY `tasks_completed_by_foreign` (`completed_by`),
  CONSTRAINT `tasks_completed_by_foreign` FOREIGN KEY (`completed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `tasks_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `tasks_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `tasks_fop_id_foreign` FOREIGN KEY (`fop_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `tasks_pop_id_foreign` FOREIGN KEY (`pop_id`) REFERENCES `pops` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `tasks_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `tasks`
--

LOCK TABLES `tasks` WRITE;
/*!40000 ALTER TABLE `tasks` DISABLE KEYS */;
/*!40000 ALTER TABLE `tasks` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `technician_custody`
--

DROP TABLE IF EXISTS `technician_custody`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `technician_custody` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `technician_id` bigint unsigned NOT NULL,
  `issued_from_pop_id` bigint unsigned DEFAULT NULL,
  `item_id` bigint unsigned NOT NULL,
  `lot_no` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `qty_remaining` decimal(12,2) NOT NULL,
  `unit_price_snapshot` decimal(12,2) DEFAULT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'issued',
  `issued_at` timestamp NOT NULL,
  `expired_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `technician_custody_technician_id_status_index` (`technician_id`,`status`),
  KEY `technician_custody_item_id_index` (`item_id`),
  KEY `technician_custody_issued_from_pop_id_foreign` (`issued_from_pop_id`),
  CONSTRAINT `technician_custody_issued_from_pop_id_foreign` FOREIGN KEY (`issued_from_pop_id`) REFERENCES `pops` (`id`) ON DELETE SET NULL,
  CONSTRAINT `technician_custody_item_id_foreign` FOREIGN KEY (`item_id`) REFERENCES `items` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `technician_custody_technician_id_foreign` FOREIGN KEY (`technician_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `technician_custody`
--

LOCK TABLES `technician_custody` WRITE;
/*!40000 ALTER TABLE `technician_custody` DISABLE KEYS */;
/*!40000 ALTER TABLE `technician_custody` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `ticket_attachments`
--

DROP TABLE IF EXISTS `ticket_attachments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `ticket_attachments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `ticket_id` bigint unsigned NOT NULL,
  `file_path` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `original_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `mime_type` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `size` bigint unsigned DEFAULT NULL,
  `uploaded_by` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `ticket_attachments_uploaded_by_foreign` (`uploaded_by`),
  KEY `ticket_attachments_ticket_id_index` (`ticket_id`),
  CONSTRAINT `ticket_attachments_ticket_id_foreign` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE,
  CONSTRAINT `ticket_attachments_uploaded_by_foreign` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `ticket_attachments`
--

LOCK TABLES `ticket_attachments` WRITE;
/*!40000 ALTER TABLE `ticket_attachments` DISABLE KEYS */;
/*!40000 ALTER TABLE `ticket_attachments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `ticket_batch_members`
--

DROP TABLE IF EXISTS `ticket_batch_members`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `ticket_batch_members` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `ticket_id` bigint unsigned NOT NULL,
  `customer_id` bigint unsigned DEFAULT NULL,
  `cid` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `phone` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `added_by` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `ticket_batch_members_customer_id_foreign` (`customer_id`),
  KEY `ticket_batch_members_added_by_foreign` (`added_by`),
  KEY `ticket_batch_members_ticket_id_index` (`ticket_id`),
  CONSTRAINT `ticket_batch_members_added_by_foreign` FOREIGN KEY (`added_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `ticket_batch_members_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE SET NULL,
  CONSTRAINT `ticket_batch_members_ticket_id_foreign` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `ticket_batch_members`
--

LOCK TABLES `ticket_batch_members` WRITE;
/*!40000 ALTER TABLE `ticket_batch_members` DISABLE KEYS */;
/*!40000 ALTER TABLE `ticket_batch_members` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `ticket_histories`
--

DROP TABLE IF EXISTS `ticket_histories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `ticket_histories` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `ticket_id` bigint unsigned NOT NULL,
  `action` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `from_status` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `to_status` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reason` text COLLATE utf8mb4_unicode_ci,
  `actor_id` bigint unsigned DEFAULT NULL,
  `happened_at` timestamp NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `ticket_histories_ticket_id_happened_at_index` (`ticket_id`,`happened_at`),
  KEY `ticket_histories_actor_action_happened_idx` (`actor_id`,`action`,`happened_at`),
  CONSTRAINT `ticket_histories_actor_id_foreign` FOREIGN KEY (`actor_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `ticket_histories_ticket_id_foreign` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `ticket_histories`
--

LOCK TABLES `ticket_histories` WRITE;
/*!40000 ALTER TABLE `ticket_histories` DISABLE KEYS */;
/*!40000 ALTER TABLE `ticket_histories` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `ticket_issue_categories`
--

DROP TABLE IF EXISTS `ticket_issue_categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `ticket_issue_categories` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `default_priority` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `sla_source` enum('paket','prioritas') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'prioritas',
  `is_batch` tinyint(1) NOT NULL DEFAULT '0',
  `badge_color` varchar(7) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `ticket_issue_categories_is_active_index` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `ticket_issue_categories`
--

LOCK TABLES `ticket_issue_categories` WRITE;
/*!40000 ALTER TABLE `ticket_issue_categories` DISABLE KEYS */;
/*!40000 ALTER TABLE `ticket_issue_categories` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `tickets`
--

DROP TABLE IF EXISTS `tickets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `tickets` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `ticket_number` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `issue_category_id` bigint unsigned DEFAULT NULL,
  `handler` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'helpdesk',
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'open',
  `resolved_at` timestamp NULL DEFAULT NULL,
  `customer_id` bigint unsigned DEFAULT NULL,
  `customer_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_address` text COLLATE utf8mb4_unicode_ci,
  `customer_village` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_phone` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reporter_phone` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_odp` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_package` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_device` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_latitude` decimal(10,7) DEFAULT NULL,
  `customer_longitude` decimal(10,7) DEFAULT NULL,
  `pop_id` bigint unsigned NOT NULL,
  `detail_keluhan` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `catatan_teknis` text COLLATE utf8mb4_unicode_ci,
  `priority` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `sla_hours` smallint unsigned DEFAULT NULL,
  `sla_deadline_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned NOT NULL,
  `fop_task_id` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `tickets_ticket_number_unique` (`ticket_number`),
  KEY `tickets_customer_id_foreign` (`customer_id`),
  KEY `tickets_fop_task_id_foreign` (`fop_task_id`),
  KEY `tickets_pop_id_created_at_index` (`pop_id`,`created_at`),
  KEY `tickets_created_by_index` (`created_by`),
  KEY `tickets_type_index` (`type`),
  KEY `tickets_issue_category_id_foreign` (`issue_category_id`),
  KEY `tickets_pop_resolved_idx` (`pop_id`,`resolved_at`),
  KEY `tickets_handler_status_idx` (`handler`,`status`),
  CONSTRAINT `tickets_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `tickets_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `tickets_fop_task_id_foreign` FOREIGN KEY (`fop_task_id`) REFERENCES `fop_tasks` (`id`) ON DELETE SET NULL,
  CONSTRAINT `tickets_issue_category_id_foreign` FOREIGN KEY (`issue_category_id`) REFERENCES `ticket_issue_categories` (`id`) ON DELETE SET NULL,
  CONSTRAINT `tickets_pop_id_foreign` FOREIGN KEY (`pop_id`) REFERENCES `pops` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `tickets`
--

LOCK TABLES `tickets` WRITE;
/*!40000 ALTER TABLE `tickets` DISABLE KEYS */;
/*!40000 ALTER TABLE `tickets` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `user_pops`
--

DROP TABLE IF EXISTS `user_pops`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_pops` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `pop_id` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_pops_user_id_pop_id_unique` (`user_id`,`pop_id`),
  KEY `user_pops_pop_id_foreign` (`pop_id`),
  CONSTRAINT `user_pops_pop_id_foreign` FOREIGN KEY (`pop_id`) REFERENCES `pops` (`id`) ON DELETE CASCADE,
  CONSTRAINT `user_pops_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `user_pops`
--

LOCK TABLES `user_pops` WRITE;
/*!40000 ALTER TABLE `user_pops` DISABLE KEYS */;
/*!40000 ALTER TABLE `user_pops` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `user_role_scope_targets`
--

DROP TABLE IF EXISTS `user_role_scope_targets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_role_scope_targets` (
  `user_role_scope_id` bigint unsigned NOT NULL,
  `pop_id` bigint unsigned NOT NULL,
  PRIMARY KEY (`user_role_scope_id`,`pop_id`),
  KEY `user_role_scope_targets_pop_id_foreign` (`pop_id`),
  CONSTRAINT `user_role_scope_targets_pop_id_foreign` FOREIGN KEY (`pop_id`) REFERENCES `pops` (`id`) ON DELETE CASCADE,
  CONSTRAINT `user_role_scope_targets_user_role_scope_id_foreign` FOREIGN KEY (`user_role_scope_id`) REFERENCES `user_role_scopes` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `user_role_scope_targets`
--

LOCK TABLES `user_role_scope_targets` WRITE;
/*!40000 ALTER TABLE `user_role_scope_targets` DISABLE KEYS */;
/*!40000 ALTER TABLE `user_role_scope_targets` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `user_role_scopes`
--

DROP TABLE IF EXISTS `user_role_scopes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_role_scopes` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `role_id` bigint unsigned NOT NULL,
  `scope_type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_role_scopes_user_id_role_id_unique` (`user_id`,`role_id`),
  KEY `user_role_scopes_role_id_foreign` (`role_id`),
  CONSTRAINT `user_role_scopes_role_id_foreign` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE,
  CONSTRAINT `user_role_scopes_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `user_role_scopes`
--

LOCK TABLES `user_role_scopes` WRITE;
/*!40000 ALTER TABLE `user_role_scopes` DISABLE KEYS */;
/*!40000 ALTER TABLE `user_role_scopes` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `user_table_preferences`
--

DROP TABLE IF EXISTS `user_table_preferences`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_table_preferences` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `table_key` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `columns` json NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_table_preferences_user_id_table_key_unique` (`user_id`,`table_key`),
  CONSTRAINT `user_table_preferences_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `user_table_preferences`
--

LOCK TABLES `user_table_preferences` WRITE;
/*!40000 ALTER TABLE `user_table_preferences` DISABLE KEYS */;
/*!40000 ALTER TABLE `user_table_preferences` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `role_id` bigint unsigned DEFAULT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email_verified_at` timestamp NULL DEFAULT NULL,
  `password` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `phone` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `is_pengajuan_barang_approver` tinyint(1) NOT NULL DEFAULT '0',
  `remember_token` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `users_email_unique` (`email`),
  KEY `users_role_id_foreign` (`role_id`),
  CONSTRAINT `users_role_id_foreign` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `users`
--

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `villages`
--

DROP TABLE IF EXISTS `villages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `villages` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `district_id` bigint unsigned NOT NULL,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `postal_code` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `villages_district_id_name_unique` (`district_id`,`name`),
  KEY `villages_postal_code_index` (`postal_code`),
  CONSTRAINT `villages_district_id_foreign` FOREIGN KEY (`district_id`) REFERENCES `districts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `villages`
--

LOCK TABLES `villages` WRITE;
/*!40000 ALTER TABLE `villages` DISABLE KEYS */;
/*!40000 ALTER TABLE `villages` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `warehouse_pop_pics`
--

DROP TABLE IF EXISTS `warehouse_pop_pics`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `warehouse_pop_pics` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `pop_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `warehouse_pop_pics_pop_id_user_id_unique` (`pop_id`,`user_id`),
  KEY `warehouse_pop_pics_user_id_foreign` (`user_id`),
  CONSTRAINT `warehouse_pop_pics_pop_id_foreign` FOREIGN KEY (`pop_id`) REFERENCES `pops` (`id`) ON DELETE CASCADE,
  CONSTRAINT `warehouse_pop_pics_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `warehouse_pop_pics`
--

LOCK TABLES `warehouse_pop_pics` WRITE;
/*!40000 ALTER TABLE `warehouse_pop_pics` DISABLE KEYS */;
/*!40000 ALTER TABLE `warehouse_pop_pics` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `webhook_outbox`
--

DROP TABLE IF EXISTS `webhook_outbox`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `webhook_outbox` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `destination` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `event` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `event_id` char(36) COLLATE utf8mb4_unicode_ci NOT NULL,
  `idempotency_key` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_id` bigint unsigned DEFAULT NULL,
  `payload` json NOT NULL,
  `status` varchar(15) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `attempts` tinyint unsigned NOT NULL DEFAULT '0',
  `next_attempt_at` timestamp NULL DEFAULT NULL,
  `response_status` smallint unsigned DEFAULT NULL,
  `last_error` text COLLATE utf8mb4_unicode_ci,
  `delivered_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `webhook_outbox_customer_id_foreign` (`customer_id`),
  KEY `webhook_outbox_status_next_attempt_at_index` (`status`,`next_attempt_at`),
  KEY `webhook_outbox_destination_created_at_index` (`destination`,`created_at`),
  KEY `webhook_outbox_event_id_index` (`event_id`),
  KEY `webhook_outbox_idempotency_key_index` (`idempotency_key`),
  CONSTRAINT `webhook_outbox_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `webhook_outbox`
--

LOCK TABLES `webhook_outbox` WRITE;
/*!40000 ALTER TABLE `webhook_outbox` DISABLE KEYS */;
/*!40000 ALTER TABLE `webhook_outbox` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `work_tools`
--

DROP TABLE IF EXISTS `work_tools`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `work_tools` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `note` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `sort_order` int unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `work_tools_code_unique` (`code`),
  KEY `work_tools_is_active_sort_order_index` (`is_active`,`sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `work_tools`
--

LOCK TABLES `work_tools` WRITE;
/*!40000 ALTER TABLE `work_tools` DISABLE KEYS */;
/*!40000 ALTER TABLE `work_tools` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `workflow_transition_permissions`
--

DROP TABLE IF EXISTS `workflow_transition_permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `workflow_transition_permissions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `from_status` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `to_status` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `permission_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `wtp_from_to_unique` (`from_status`,`to_status`)
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `workflow_transition_permissions`
--

LOCK TABLES `workflow_transition_permissions` WRITE;
/*!40000 ALTER TABLE `workflow_transition_permissions` DISABLE KEYS */;
INSERT INTO `workflow_transition_permissions` VALUES (1,'pending','terjadwal','task.manage','2026-11-26 08:49:03'),(2,'pending','dibatalkan','task.cancel','2026-11-26 08:49:03'),(3,'pending','rejected','task.reject','2026-11-26 08:49:03'),(4,'pending','pending','task.execute','2026-11-26 08:49:03'),(5,'terjadwal','in_progress','task.execute','2026-11-26 08:49:03'),(6,'in_progress','selesai','task.execute','2026-11-26 08:49:03'),(7,'selesai','approved','task.approve','2026-11-26 08:49:03'),(8,'selesai','rejected','task.reject','2026-11-26 08:49:03'),(9,'terjadwal','pending','task.execute','2026-11-26 08:49:03'),(10,'in_progress','pending','task.execute','2026-11-26 08:49:03'),(11,'terjadwal','dibatalkan','task.cancel','2026-11-26 08:49:03'),(12,'in_progress','dibatalkan','task.cancel','2026-11-26 08:49:03');
/*!40000 ALTER TABLE `workflow_transition_permissions` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-11-26  9:11:58
