-- ============================================================================
-- sql/optimize_indexes.sql
-- Idempotent MySQL index optimization script for `chart_tracking` database
-- Safe to re-run: checks both table existence and index existence before DDL.
-- ============================================================================

DELIMITER $$

DROP PROCEDURE IF EXISTS sp_add_index_if_missing $$

CREATE PROCEDURE sp_add_index_if_missing(
    IN p_table_name VARCHAR(64),
    IN p_index_name VARCHAR(64),
    IN p_index_cols VARCHAR(255)
)
BEGIN
    DECLARE v_table_exists INT DEFAULT 0;
    DECLARE v_index_exists INT DEFAULT 0;

    SELECT COUNT(*) INTO v_table_exists
    FROM INFORMATION_SCHEMA.TABLES
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = p_table_name;

    IF v_table_exists > 0 THEN
        SELECT COUNT(*) INTO v_index_exists
        FROM INFORMATION_SCHEMA.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = p_table_name
          AND INDEX_NAME = p_index_name;

        IF v_index_exists = 0 THEN
            SET @ddl = CONCAT(
                'ALTER TABLE `', p_table_name, '` ADD INDEX `', p_index_name, '` (', p_index_cols, ')'
            );
            PREPARE stmt FROM @ddl;
            EXECUTE stmt;
            DEALLOCATE PREPARE stmt;
        END IF;
    END IF;
END $$

DELIMITER ;

-- ============================================================================
-- 1. Core table: chart_tracking
-- ============================================================================

-- Date-range & fiscal-year dashboard filtering
CALL sp_add_index_if_missing('chart_tracking', 'idx_ct_discharge_date', '`discharge_date`');

-- Monthly report & dashboard month/year queries + chronological ordering
CALL sp_add_index_if_missing('chart_tracking', 'idx_ct_discharge_ym_date', '`discharge_year`, `discharge_month`, `discharge_date`');

-- Overdue report: unreturned charts past doctor SLA
CALL sp_add_index_if_missing('chart_tracking', 'idx_ct_overdue_doc', '`doctor_received_date`, `sent_to_doctor_date`');

-- Recent scans today (sargable created_at range predicate)
CALL sp_add_index_if_missing('chart_tracking', 'idx_ct_created_at', '`created_at`');

-- Doctor filter & per-doctor joins/counts
CALL sp_add_index_if_missing('chart_tracking', 'idx_ct_doctor_id', '`doctor_id`');

-- Status filter & status pie grouping
CALL sp_add_index_if_missing('chart_tracking', 'idx_ct_chart_status', '`chart_status`');

-- AN lookup (barcode scan & duplicate check)
-- Note: After verifying no duplicate AN rows exist (`SELECT an, COUNT(*) c FROM chart_tracking GROUP BY an HAVING c > 1`),
-- you may optionally upgrade this index to UNIQUE:
--   ALTER TABLE `chart_tracking` DROP INDEX `idx_ct_an`, ADD UNIQUE INDEX `uq_ct_an` (`an`);
CALL sp_add_index_if_missing('chart_tracking', 'idx_ct_an', '`an`');

-- ============================================================================
-- 2. Log tables: chart_tracking_log & scan_logs
-- ============================================================================

CALL sp_add_index_if_missing('chart_tracking_log', 'idx_ctl_chart_id', '`chart_id`');
CALL sp_add_index_if_missing('chart_tracking_log', 'idx_ctl_an', '`an`');

CALL sp_add_index_if_missing('scan_logs', 'idx_sl_chart_id', '`chart_id`');
CALL sp_add_index_if_missing('scan_logs', 'idx_sl_an', '`an`');

-- Cleanup helper procedure
DROP PROCEDURE IF EXISTS sp_add_index_if_missing;
