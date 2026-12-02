-- AMAN / NON-DESTRUKTIF: cuma nambah 1 kolom nullable, gak ngubah/menghapus data yang sudah ada.
ALTER TABLE `ar_receivables`
    ADD COLUMN `tambahan_tempo_hari` TINYINT UNSIGNED NULL DEFAULT NULL AFTER `jatuh_tempo_hari`;

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_01_101017_add_tambahan_tempo_hari_to_ar_receivables_table', batch_baru
FROM (SELECT COALESCE(MAX(batch), 0) + 1 AS batch_baru FROM `migrations`) AS t;
