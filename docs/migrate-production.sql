-- =====================================================================
-- Migrasi tambahan My Portofolio — 2 Desember 2026
--
-- SIFAT: ADDITIVE ONLY.
--   * Tidak ada DROP TABLE / DROP COLUMN / DELETE / UPDATE data.
--   * Hanya menambah 1 kolom, 5 index, dan 1 tabel `jobs`.
--   * Aman dijalankan berulang (idempotent): objek yang sudah ada dilewati.
--
-- SEBELUM MENJALANKAN:
--   mysqldump -h HOST -u USER -p NAMA_DB > backup_$(date +%F_%H%M).sql
--
-- CARA PAKAI:
--   mysql -h HOST -u USER -p NAMA_DB < docs/migrate-production.sql
--
-- Setelah script ini, `php artisan migrate:status` akan menampilkan ketiga
-- migrasi sebagai "Ran" dan `php artisan migrate` tidak akan menjalankannya
-- ulang.
-- =====================================================================

SET NAMES utf8mb4;

DROP PROCEDURE IF EXISTS portfolio_migrate_2026_12_02;

DELIMITER $$

CREATE PROCEDURE portfolio_migrate_2026_12_02()
BEGIN
    DECLARE v_batch INT DEFAULT 1;

    IF EXISTS (
        SELECT 1 FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'migrations'
    ) THEN
        SELECT COALESCE(MAX(batch), 0) + 1 INTO v_batch FROM migrations;
    END IF;

    -- -----------------------------------------------------------------
    -- 1. personal_access_tokens.expires_at (dibutuhkan Sanctum 4)
    -- -----------------------------------------------------------------
    IF EXISTS (
        SELECT 1 FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'personal_access_tokens'
    ) AND NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'personal_access_tokens'
          AND COLUMN_NAME = 'expires_at'
    ) THEN
        ALTER TABLE personal_access_tokens
            ADD COLUMN expires_at TIMESTAMP NULL DEFAULT NULL AFTER abilities;
    END IF;

    -- -----------------------------------------------------------------
    -- 2. Index performa
    -- -----------------------------------------------------------------
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'pages'
          AND INDEX_NAME = 'pages_publish_publish_time_index'
    ) THEN
        ALTER TABLE pages
            ADD INDEX pages_publish_publish_time_index (publish, publish_time);
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'list_components'
          AND INDEX_NAME = 'list_components_page_id_order_number_index'
    ) THEN
        ALTER TABLE list_components
            ADD INDEX list_components_page_id_order_number_index (page_id, order_number);
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'message_list'
          AND INDEX_NAME = 'message_list_created_at_index'
    ) THEN
        ALTER TABLE message_list
            ADD INDEX message_list_created_at_index (created_at);
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'images'
          AND INDEX_NAME = 'images_created_at_index'
    ) THEN
        ALTER TABLE images
            ADD INDEX images_created_at_index (created_at);
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'components'
          AND INDEX_NAME = 'components_name_index'
    ) THEN
        ALTER TABLE components
            ADD INDEX components_name_index (name);
    END IF;

    -- -----------------------------------------------------------------
    -- 3. Tabel queue (untuk email async)
    -- -----------------------------------------------------------------
    CREATE TABLE IF NOT EXISTS jobs (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        queue VARCHAR(255) NOT NULL,
        payload LONGTEXT NOT NULL,
        attempts TINYINT UNSIGNED NOT NULL,
        reserved_at INT UNSIGNED NULL,
        available_at INT UNSIGNED NOT NULL,
        created_at INT UNSIGNED NOT NULL,
        PRIMARY KEY (id),
        INDEX jobs_queue_index (queue)
    ) ENGINE = InnoDB;

    -- -----------------------------------------------------------------
    -- 4. Catat migrasi supaya tidak dijalankan ulang oleh artisan
    -- -----------------------------------------------------------------
    IF EXISTS (
        SELECT 1 FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'migrations'
    ) THEN
        IF NOT EXISTS (
            SELECT 1 FROM migrations
            WHERE migration = '2026_12_02_000000_add_expires_at_to_personal_access_tokens_table'
        ) THEN
            INSERT INTO migrations (migration, batch)
            VALUES ('2026_12_02_000000_add_expires_at_to_personal_access_tokens_table', v_batch);
        END IF;

        IF NOT EXISTS (
            SELECT 1 FROM migrations
            WHERE migration = '2026_12_02_000001_add_performance_indexes'
        ) THEN
            INSERT INTO migrations (migration, batch)
            VALUES ('2026_12_02_000001_add_performance_indexes', v_batch);
        END IF;

        IF NOT EXISTS (
            SELECT 1 FROM migrations
            WHERE migration = '2026_12_02_000002_create_jobs_table'
        ) THEN
            INSERT INTO migrations (migration, batch)
            VALUES ('2026_12_02_000002_create_jobs_table', v_batch);
        END IF;
    END IF;
END$$

DELIMITER ;

CALL portfolio_migrate_2026_12_02();

DROP PROCEDURE IF EXISTS portfolio_migrate_2026_12_02;

-- =====================================================================
-- VERIFIKASI (jalankan manual setelah script):
--
--   SHOW COLUMNS FROM personal_access_tokens LIKE 'expires_at';
--   SHOW INDEX FROM pages WHERE Key_name = 'pages_publish_publish_time_index';
--   SHOW INDEX FROM list_components WHERE Key_name = 'list_components_page_id_order_number_index';
--   SHOW INDEX FROM message_list WHERE Key_name = 'message_list_created_at_index';
--   SHOW INDEX FROM images WHERE Key_name = 'images_created_at_index';
--   SHOW INDEX FROM components WHERE Key_name = 'components_name_index';
--   SHOW TABLES LIKE 'jobs';
--   SELECT migration, batch FROM migrations WHERE migration LIKE '2026_12_02_%';
-- =====================================================================
