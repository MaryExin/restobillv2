-- New definitions designed from the existing POS API SQL contracts.
-- These tables were absent from the audited Grumpy exports and local metadata;
-- they are not represented as recovered legacy schemas. Existing tables are
-- never altered. No application rows, accounts, or settings are seeded.
-- Run the first three CREATE statements in the configured PRIMARY database.

CREATE TABLE IF NOT EXISTS `tbl_pos_printers` (
  `seq` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `printer_name` VARCHAR(255) NOT NULL,
  `printer_type` VARCHAR(100) NOT NULL,
  `doc_type` VARCHAR(100) NOT NULL,
  `sequence_order` INT NOT NULL DEFAULT 1,
  `category_code` VARCHAR(100) NULL,
  `unit_code` VARCHAR(100) NULL,
  `terminal_number` VARCHAR(30) NULL,
  `usertracker` VARCHAR(100) NULL,
  `deletestatus` VARCHAR(20) NOT NULL DEFAULT 'Active',
  PRIMARY KEY (`seq`),
  KEY `idx_pos_printers_active_order` (`deletestatus`, `sequence_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `tbl_toggle_kiosks_type` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `qr_item_printing` TINYINT(1) NOT NULL DEFAULT 0,
  `qr_reader` TINYINT(1) NOT NULL DEFAULT 0,
  `payment_syncing` TINYINT(1) NOT NULL DEFAULT 0,
  `automatic_to_payment` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Order identifiers remain strings, including leading zeroes. The key makes
-- import_order_ids.php's INSERT IGNORE skip repeated identifiers.
CREATE TABLE IF NOT EXISTS `tbl_order_id` (
  `order_id` VARCHAR(255) NOT NULL,
  PRIMARY KEY (`order_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Run this CREATE statement only in the configured REPORT database.
-- Job state is durable; nullable lease/timestamp fields are intentionally
-- compatible with the API's short initialization INSERT and resumable phases.
CREATE TABLE IF NOT EXISTS `tbl_pos_report_backfill_jobs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `job_key` VARCHAR(100) NOT NULL,
  `source_database` VARCHAR(64) NOT NULL,
  `period_start` DATE NOT NULL,
  `period_end_exclusive` DATE NOT NULL,
  `cutoff_at` DATETIME NOT NULL,
  `cutoff_source_id` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `cutoff_shift_id` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `source_cursor_id` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `shift_cursor_id` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `skip_interval` INT UNSIGNED NOT NULL DEFAULT 0,
  `phase` VARCHAR(20) NOT NULL DEFAULT 'initializing',
  `status` VARCHAR(20) NOT NULL DEFAULT 'pending',
  `source_total_count` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `source_processed_count` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `shift_total_count` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `shift_processed_count` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `attempt_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `lease_token` VARCHAR(64) NULL,
  `lease_expires_at` DATETIME NULL,
  `last_error` TEXT NULL,
  `started_at` DATETIME NULL,
  `heartbeat_at` DATETIME NULL,
  `completed_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pos_report_backfill_job` (`job_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
