-- KPI Tahap 2: Pengaturan KPI (2026-12-07)
-- AMAN / NON-DESTRUKTIF: hanya MEMBUAT 3 tabel baru + mengisi angka awal dari Excel KPI SMT II 2026.
-- Tidak ada tabel/data lama yang diubah atau dihapus.
-- Jalankan SEKALI di phpMyAdmin production, SETELAH SQL 2026-12-05-omset-parsial-per-kae.sql
-- dan SEBELUM file aplikasinya diupload.

CREATE TABLE `kpi_settings` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `jabatan` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `indikator` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `tahun` smallint unsigned NOT NULL,
  `bulan` tinyint unsigned NOT NULL,
  `target` decimal(18,2) NOT NULL,
  `bobot` decimal(6,2) NOT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `kpi_settings_unik` (`jabatan`,`indikator`,`tahun`,`bulan`),
  KEY `kpi_settings_updated_by_foreign` (`updated_by`),
  CONSTRAINT `kpi_settings_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `kpi_manual_values` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `jabatan` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `indikator` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `tahun` smallint unsigned NOT NULL,
  `bulan` tinyint unsigned NOT NULL,
  `nilai` decimal(10,2) NOT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `kpi_manual_values_unik` (`jabatan`,`indikator`,`tahun`,`bulan`),
  KEY `kpi_manual_values_updated_by_foreign` (`updated_by`),
  CONSTRAINT `kpi_manual_values_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `kpi_omset_historis` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `kae_code` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `tahun` smallint unsigned NOT NULL,
  `bulan` tinyint unsigned NOT NULL,
  `omset` decimal(18,2) NOT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `kpi_omset_historis_unik` (`kae_code`,`tahun`,`bulan`),
  KEY `kpi_omset_historis_updated_by_foreign` (`updated_by`),
  CONSTRAINT `kpi_omset_historis_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `kpi_settings` (`jabatan`, `indikator`, `tahun`, `bulan`, `target`, `bobot`, `created_at`, `updated_at`) VALUES
('manager', 'revenue_achievement', 2026, 7, 5800000000.00, 35.00, NOW(), NOW()),
('manager', 'revenue_growth', 2026, 7, 5.00, 5.00, NOW(), NOW()),
('manager', 'running_agent', 2026, 7, 200.00, 35.00, NOW(), NOW()),
('manager', 'on_time_payment', 2026, 7, 15.00, 25.00, NOW(), NOW()),
('sales_lead', 'revenue_achievement', 2026, 7, 5800000000.00, 35.00, NOW(), NOW()),
('sales_lead', 'revenue_growth', 2026, 7, 5.00, 5.00, NOW(), NOW()),
('sales_lead', 'running_agent', 2026, 7, 200.00, 35.00, NOW(), NOW()),
('sales_lead', 'on_time_payment', 2026, 7, 20.00, 15.00, NOW(), NOW()),
('sales_lead', 'visit_effectiveness', 2026, 7, 100.00, 10.00, NOW(), NOW()),
('kae_C', 'revenue_achievement', 2026, 7, 2958000000.00, 35.00, NOW(), NOW()),
('kae_C', 'revenue_growth', 2026, 7, 5.00, 5.00, NOW(), NOW()),
('kae_C', 'running_agent', 2026, 7, 90.00, 35.00, NOW(), NOW()),
('kae_C', 'on_time_payment', 2026, 7, 20.00, 15.00, NOW(), NOW()),
('kae_C', 'response_rate', 2026, 7, 100.00, 10.00, NOW(), NOW()),
('kae_B', 'revenue_achievement', 2026, 7, 2842000000.00, 35.00, NOW(), NOW()),
('kae_B', 'revenue_growth', 2026, 7, 5.00, 5.00, NOW(), NOW()),
('kae_B', 'running_agent', 2026, 7, 110.00, 35.00, NOW(), NOW()),
('kae_B', 'on_time_payment', 2026, 7, 20.00, 15.00, NOW(), NOW()),
('kae_B', 'response_rate', 2026, 7, 100.00, 10.00, NOW(), NOW()),
('partnership_lead', 'lms_setup', 2026, 7, 75.00, 20.00, NOW(), NOW()),
('partnership_lead', 'ppm_rate', 2026, 7, 75.00, 20.00, NOW(), NOW()),
('partnership_lead', 'revenue_success', 2026, 7, 100.00, 30.00, NOW(), NOW()),
('partnership_lead', 'event_activation', 2026, 7, 100.00, 20.00, NOW(), NOW()),
('partnership_lead', 'pricing_compliance', 2026, 7, 85.00, 10.00, NOW(), NOW()),
('kae_development', 'lms_setup', 2026, 7, 75.00, 25.00, NOW(), NOW()),
('kae_development', 'profiling', 2026, 7, 75.00, 25.00, NOW(), NOW()),
('kae_development', 'ppm_rate', 2026, 7, 75.00, 25.00, NOW(), NOW()),
('kae_development', 'revenue_success', 2026, 7, 85.00, 25.00, NOW(), NOW()),
('kae_C', 'revenue_achievement', 2026, 8, 2900000000.00, 35.00, NOW(), NOW()),
('kae_B', 'revenue_achievement', 2026, 8, 2900000000.00, 35.00, NOW(), NOW()),
('manager', 'revenue_achievement', 2026, 11, 6000000000.00, 35.00, NOW(), NOW()),
('sales_lead', 'revenue_achievement', 2026, 11, 6000000000.00, 35.00, NOW(), NOW()),
('kae_C', 'revenue_achievement', 2026, 11, 3000000000.00, 35.00, NOW(), NOW()),
('kae_B', 'revenue_achievement', 2026, 11, 3000000000.00, 35.00, NOW(), NOW());

INSERT INTO `kpi_manual_values` (`jabatan`, `indikator`, `tahun`, `bulan`, `nilai`, `created_at`, `updated_at`) VALUES
('manager', 'on_time_payment', 2026, 7, 10.00, NOW(), NOW()),
('manager', 'on_time_payment', 2026, 8, 11.00, NOW(), NOW()),
('manager', 'on_time_payment', 2026, 9, 11.00, NOW(), NOW()),
('manager', 'on_time_payment', 2026, 10, 10.00, NOW(), NOW()),
('manager', 'on_time_payment', 2026, 11, 9.00, NOW(), NOW()),
('sales_lead', 'on_time_payment', 2026, 7, 10.00, NOW(), NOW()),
('sales_lead', 'on_time_payment', 2026, 8, 11.00, NOW(), NOW()),
('sales_lead', 'on_time_payment', 2026, 9, 11.00, NOW(), NOW()),
('sales_lead', 'on_time_payment', 2026, 10, 11.00, NOW(), NOW()),
('sales_lead', 'on_time_payment', 2026, 11, 9.00, NOW(), NOW()),
('sales_lead', 'visit_effectiveness', 2026, 7, 100.00, NOW(), NOW()),
('sales_lead', 'visit_effectiveness', 2026, 8, 100.00, NOW(), NOW()),
('sales_lead', 'visit_effectiveness', 2026, 9, 100.00, NOW(), NOW()),
('sales_lead', 'visit_effectiveness', 2026, 10, 100.00, NOW(), NOW()),
('sales_lead', 'visit_effectiveness', 2026, 11, 100.00, NOW(), NOW()),
('kae_C', 'on_time_payment', 2026, 7, 10.00, NOW(), NOW()),
('kae_C', 'on_time_payment', 2026, 8, 12.00, NOW(), NOW()),
('kae_C', 'on_time_payment', 2026, 9, 12.00, NOW(), NOW()),
('kae_C', 'on_time_payment', 2026, 10, 10.00, NOW(), NOW()),
('kae_C', 'on_time_payment', 2026, 11, 5.00, NOW(), NOW()),
('kae_B', 'on_time_payment', 2026, 7, 11.00, NOW(), NOW()),
('kae_B', 'on_time_payment', 2026, 8, 10.00, NOW(), NOW()),
('kae_B', 'on_time_payment', 2026, 9, 11.00, NOW(), NOW()),
('kae_B', 'on_time_payment', 2026, 10, 10.00, NOW(), NOW()),
('kae_B', 'on_time_payment', 2026, 11, 5.00, NOW(), NOW()),
('partnership_lead', 'event_activation', 2026, 7, 75.00, NOW(), NOW()),
('partnership_lead', 'event_activation', 2026, 8, 75.00, NOW(), NOW()),
('partnership_lead', 'event_activation', 2026, 9, 75.00, NOW(), NOW()),
('partnership_lead', 'event_activation', 2026, 10, 100.00, NOW(), NOW()),
('partnership_lead', 'event_activation', 2026, 11, 100.00, NOW(), NOW());

INSERT INTO `kpi_omset_historis` (`kae_code`, `tahun`, `bulan`, `omset`, `created_at`, `updated_at`) VALUES
('B', 2025, 1, 1368550890.00, NOW(), NOW()),
('B', 2025, 2, 2089579940.00, NOW(), NOW()),
('B', 2025, 3, 1810391150.00, NOW(), NOW()),
('B', 2025, 4, 2696285360.00, NOW(), NOW()),
('B', 2025, 5, 2080493950.00, NOW(), NOW()),
('B', 2025, 6, 2463609220.00, NOW(), NOW()),
('B', 2025, 7, 1901761580.00, NOW(), NOW()),
('B', 2025, 8, 2562759630.00, NOW(), NOW()),
('B', 2025, 9, 1874704330.00, NOW(), NOW()),
('B', 2025, 10, 2704600160.00, NOW(), NOW()),
('B', 2025, 11, 2248307840.00, NOW(), NOW()),
('B', 2025, 12, 2582440040.00, NOW(), NOW()),
('C', 2025, 1, 3085142140.00, NOW(), NOW()),
('C', 2025, 2, 2975036810.00, NOW(), NOW()),
('C', 2025, 3, 2152388630.00, NOW(), NOW()),
('C', 2025, 4, 3479592700.00, NOW(), NOW()),
('C', 2025, 5, 4061256710.00, NOW(), NOW()),
('C', 2025, 6, 2510523190.00, NOW(), NOW()),
('C', 2025, 7, 2428354260.00, NOW(), NOW()),
('C', 2025, 8, 2981292790.00, NOW(), NOW()),
('C', 2025, 9, 2280503150.00, NOW(), NOW()),
('C', 2025, 10, 3315922960.00, NOW(), NOW()),
('C', 2025, 11, 2874546750.00, NOW(), NOW()),
('C', 2025, 12, 3062402030.00, NOW(), NOW());

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_07_000000_create_kpi_pengaturan_tables', batch_baru
FROM (SELECT COALESCE(MAX(batch), 0) + 1 AS batch_baru FROM `migrations`) AS t;
