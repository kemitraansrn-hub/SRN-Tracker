-- =============================================================
-- Tanggal persiapan : 2026-12-01
-- Fitur             : Red Zone manual (tombol + wajib bukti chat) +
--                     persiapan replikasi Follow Up ke Set Up LMS &
--                     Tracking Performance (kolom `tahap`)
-- Migration asal    : database/migrations/2026_12_01_035453_add_tahap_dan_bukti_chat_to_development_followup_logs_table.php
-- (sudah dijalankan & ditest di database lokal dev lewat `php artisan migrate`)
--
-- >>> BACKUP DATABASE PRODUCTION SEBELUM MENJALANKAN SQL INI <<<
--
-- Sifat perubahan: AMAN / NON-DESTRUKTIF.
-- Cuma nambah 2 kolom baru yang boleh kosong/ada default di tabel
-- `development_followup_logs`. TIDAK ada DROP, TIDAK ada ubah tipe kolom
-- lain, TIDAK ada hapus/ubah data yang sudah ada -- baris lama otomatis
-- keisi `tahap` = 'profiling' (default), sesuai memang itu satu-satunya
-- tahap yang ada sejauh ini.
-- =============================================================

-- 1) Tambah kolom tahap (default 'profiling', ngisi baris lama otomatis)
--    dan bukti_chat (nullable, buat tombol Red Zone manual)
ALTER TABLE `development_followup_logs`
    ADD COLUMN `tahap` VARCHAR(255) NOT NULL DEFAULT 'profiling' AFTER `mitra_id`,
    ADD COLUMN `bukti_chat` VARCHAR(255) NULL DEFAULT NULL AFTER `catatan`;

-- 2) Catat migration ini sebagai "sudah jalan" di tabel migrations,
--    supaya Laravel tidak mencoba menjalankannya lagi otomatis nanti.
--    (batch diambil otomatis = batch terakhir yang ada di production + 1)
--    Catatan: dibungkus pakai subquery FROM (derived table) karena MySQL
--    tidak boleh INSERT ke tabel yang sama sambil SELECT langsung dari
--    tabel itu di VALUES (error #1093).
INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_01_035453_add_tahap_dan_bukti_chat_to_development_followup_logs_table', `batch_baru`
FROM (SELECT COALESCE(MAX(`batch`), 0) + 1 AS `batch_baru` FROM `migrations`) AS `t`;

-- =============================================================
-- Cara cek setelah dijalankan:
--   DESCRIBE development_followup_logs;   -> harus ada kolom `tahap`
--     (varchar, default 'profiling') dan `bukti_chat` (varchar, nullable)
--   SELECT tahap, COUNT(*) FROM development_followup_logs GROUP BY tahap;
--   -> semua baris lama harus kebaca 'profiling'
--   SELECT * FROM migrations WHERE migration = '2026_12_01_035453_add_tahap_dan_bukti_chat_to_development_followup_logs_table';
--   -> harus muncul 1 baris
-- =============================================================
