-- Omset Parsial per KAE (2026-12-05)
-- AMAN / NON-DESTRUKTIF: nambah 1 kolom nullable + ganti aturan "1 angka per bulan"
-- jadi "1 angka per bulan per KAE". Data parsial yang sudah ada TIDAK diubah/dihapus.
-- Jalankan SEKALI di phpMyAdmin production, SEBELUM file aplikasinya diupload.

ALTER TABLE `omset_parsials`
    ADD COLUMN `kae_code` VARCHAR(20) NULL DEFAULT NULL AFTER `tahun`;

ALTER TABLE `omset_parsials`
    DROP INDEX `omset_parsials_bulan_tahun_unique`,
    ADD UNIQUE KEY `omset_parsials_bulan_tahun_kae_unique` (`bulan`, `tahun`, `kae_code`);

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_05_000000_add_kae_code_to_omset_parsials_table', batch_baru
FROM (SELECT COALESCE(MAX(batch), 0) + 1 AS batch_baru FROM `migrations`) AS t;
