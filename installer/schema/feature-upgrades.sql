-- Apply to the same LOCAL database used by backend/api/config.php.
-- Existing POS transaction/counter/log tables must use InnoDB for atomic acceptance.
-- For item notes also apply 2026-10-21_pos_order_item_instruction.sql.
CREATE TABLE IF NOT EXISTS `tbl_pos_qr_hosts` (
    `category_code` VARCHAR(100) NOT NULL,
    `unit_code` VARCHAR(100) NOT NULL,
    `host_token` CHAR(64) NOT NULL,
    `created_at` DATETIME NOT NULL,
    PRIMARY KEY (category_code, unit_code),
    UNIQUE KEY uq_qr_host_token (host_token)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `tbl_pos_qr_orders` (
    `order_id` CHAR(36) NOT NULL,
    `category_code` VARCHAR(100) NOT NULL,
    `unit_code` VARCHAR(100) NOT NULL,
    `request_id` CHAR(36) NOT NULL,
    `continuation_order_id` CHAR(36) NULL,
    `request_hash` CHAR(64) NOT NULL,
    `tracking_token` CHAR(64) NOT NULL,
    `customer_name` VARCHAR(120) NULL,
    `customer_head_count` SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    `table_number` VARCHAR(100) NULL,
    `order_type` VARCHAR(30) NOT NULL,
    `notes` VARCHAR(1000) NULL,
    `subtotal_amount` DECIMAL(14,2) NOT NULL,
    `service_charge_amount` DECIMAL(14,2) NOT NULL DEFAULT 0,
    `total_amount` DECIMAL(14,2) NOT NULL,
    `status` ENUM('pending','accepted','rejected') NOT NULL DEFAULT 'pending',
    `transaction_id` BIGINT UNSIGNED NULL,
    `order_slip_no` BIGINT UNSIGNED NULL,
    `terminal_number` VARCHAR(30) NULL,
    `processed_by` VARCHAR(100) NULL,
    `rejection_reason` VARCHAR(255) NULL,
    `created_at` DATETIME NOT NULL,
    `processed_at` DATETIME NULL,
    PRIMARY KEY (order_id),
    UNIQUE KEY uq_qr_request (category_code, unit_code, request_id),
    KEY ix_qr_pending (category_code, unit_code, status, created_at),
    KEY ix_qr_transaction (category_code, unit_code, transaction_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `tbl_pos_qr_order_items` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `order_id` CHAR(36) NOT NULL,
    `product_id` VARCHAR(100) NOT NULL,
    `item_name` VARCHAR(255) NOT NULL,
    `item_category` VARCHAR(255) NOT NULL,
    `sku` VARCHAR(100) NULL,
    `quantity` SMALLINT UNSIGNED NOT NULL,
    `unit_cost` DECIMAL(14,4) NOT NULL,
    `selling_price` DECIMAL(14,4) NOT NULL,
    `vatable` VARCHAR(20) NOT NULL,
    `is_discountable` VARCHAR(20) NOT NULL,
    `item_instruction` VARCHAR(500) NULL,
    PRIMARY KEY (id),
    KEY ix_qr_item_order (order_id),
    CONSTRAINT fk_qr_item_order FOREIGN KEY (order_id)
        REFERENCES tbl_pos_qr_orders (order_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE `tbl_pos_qr_orders` ADD COLUMN `continuation_order_id` CHAR(36) NULL AFTER `request_id`;

ALTER TABLE `tbl_pos_transactions_detailed` ADD COLUMN `item_instruction` TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL AFTER `order_status`;

ALTER TABLE `tbl_pos_transactions_discounts` ADD COLUMN `vat_exemption` DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER `discount_amount`;

-- Additive structures audited from the existing Grumpy schema; no store rows.

CREATE TABLE IF NOT EXISTS `tbl_pos_product_groups` (
  `build_code` varchar(64) NOT NULL,
  `scope_key` varchar(64) NOT NULL DEFAULT '',
  `enabled` tinyint(4) NOT NULL DEFAULT 0,
  `group_name` varchar(100) NOT NULL DEFAULT 'Products',
  `size_name` varchar(64) NOT NULL DEFAULT '',
  `variant_name` varchar(100) NOT NULL DEFAULT '',
  `allow_half` tinyint(4) NOT NULL DEFAULT 0,
  `allow_half_and_half` tinyint(4) NOT NULL DEFAULT 0,
  `active_variant` varchar(266) GENERATED ALWAYS AS (case when `enabled` = 1 then concat(trim(`group_name`),convert(char(31) using utf8mb4),trim(`size_name`),convert(char(31) using utf8mb4),trim(`variant_name`)) else NULL end) STORED,
  `revision` bigint(20) unsigned NOT NULL DEFAULT 1,
  `usertracker` varchar(64) DEFAULT NULL,
  `createdtime` datetime NOT NULL DEFAULT current_timestamp(),
  `updatedtime` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`build_code`),
  UNIQUE KEY `uq_product_group_variant` (`scope_key`,`active_variant`),
  KEY `idx_product_group` (`enabled`,`group_name`,`size_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `tbl_pos_product_group_aliases` (
  `source_build_code` varchar(64) NOT NULL,
  `canonical_build_code` varchar(64) NOT NULL,
  `size_id` varchar(64) NOT NULL DEFAULT '',
  `scope_key` varchar(64) NOT NULL DEFAULT '',
  `enabled` tinyint(4) NOT NULL DEFAULT 1,
  `revision` bigint(20) unsigned NOT NULL DEFAULT 1,
  `usertracker` varchar(64) DEFAULT NULL,
  `createdtime` datetime NOT NULL DEFAULT current_timestamp(),
  `updatedtime` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`source_build_code`),
  KEY `idx_product_group_alias_target` (`canonical_build_code`,`enabled`),
  KEY `idx_product_group_alias_size` (`size_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `tbl_pos_product_group_selections` (
  `pos_detail_id` bigint(20) unsigned NOT NULL,
  `transaction_id` varchar(64) NOT NULL,
  `category_code` varchar(64) NOT NULL,
  `unit_code` varchar(64) NOT NULL,
  `selection_id` varchar(64) NOT NULL,
  `group_selection_json` longtext NOT NULL,
  `line_label` varchar(600) NOT NULL,
  `createdtime` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`pos_detail_id`),
  KEY `idx_pos_group_transaction` (`transaction_id`,`category_code`,`unit_code`,`selection_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `tbl_pos_product_group_sizes` (
  `size_id` varchar(64) NOT NULL,
  `build_code` varchar(64) NOT NULL,
  `size_name` varchar(64) NOT NULL,
  `enabled` tinyint(4) NOT NULL DEFAULT 1,
  `recipe_configured` tinyint(4) NOT NULL DEFAULT 0,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`size_id`),
  UNIQUE KEY `uq_product_group_size` (`build_code`,`size_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `tbl_pos_product_group_size_components` (
  `size_id` varchar(64) NOT NULL,
  `component_code` varchar(64) NOT NULL,
  `component_class` varchar(2) NOT NULL,
  `qty` decimal(18,6) NOT NULL,
  `description` varchar(255) NOT NULL DEFAULT '',
  `uom` varchar(32) NOT NULL DEFAULT 'PC',
  `uomval` decimal(18,6) NOT NULL DEFAULT 1.000000,
  `category` varchar(100) NOT NULL DEFAULT '',
  `cost_per_uom` decimal(18,6) NOT NULL DEFAULT 0.000000,
  PRIMARY KEY (`size_id`,`component_code`,`component_class`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `tbl_pos_product_group_size_prices` (
  `size_id` varchar(64) NOT NULL,
  `pricing_category` varchar(64) NOT NULL,
  `srp` decimal(18,4) NOT NULL,
  `cost_per_uom` decimal(18,6) NOT NULL DEFAULT 0.000000,
  PRIMARY KEY (`size_id`,`pricing_category`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `tbl_pos_developer_account` (
  `singleton_id` tinyint(3) unsigned NOT NULL,
  `subject_id` int(11) NOT NULL,
  `username` varchar(255) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `display_name` varchar(120) NOT NULL,
  `email` varchar(255) NOT NULL,
  `is_enabled` tinyint(1) NOT NULL DEFAULT 0,
  `credential_version` int(10) unsigned NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`singleton_id`),
  UNIQUE KEY `uq_tbl_pos_developer_account_subject` (`subject_id`),
  UNIQUE KEY `uq_tbl_pos_developer_account_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `tbl_pos_permissions` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `permission_group` varchar(60) NOT NULL,
  `permission_key` varchar(80) NOT NULL,
  `permission_name` varchar(120) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `is_locked` tinyint(1) NOT NULL DEFAULT 0,
  `is_developer_only` tinyint(1) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_tbl_pos_permissions_key` (`permission_group`,`permission_key`),
  KEY `idx_tbl_pos_permissions_active` (`is_active`),
  KEY `idx_tbl_pos_permissions_group` (`permission_group`)
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `tbl_pos_roles` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `role_key` varchar(80) NOT NULL,
  `role_value` varchar(64) NOT NULL,
  `role_name` varchar(100) NOT NULL,
  `role_tokens_json` text DEFAULT NULL,
  `is_system` tinyint(1) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `created_by` varchar(80) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_tbl_pos_roles_role_key` (`role_key`),
  UNIQUE KEY `uq_tbl_pos_roles_role_value` (`role_value`),
  KEY `idx_tbl_pos_roles_active` (`is_active`)
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `tbl_pos_role_permissions` (
  `role_id` int(10) unsigned NOT NULL,
  `permission_id` int(10) unsigned NOT NULL,
  `can_access` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`role_id`,`permission_id`),
  KEY `idx_tbl_pos_role_permissions_permission` (`permission_id`),
  CONSTRAINT `fk_tbl_pos_role_permissions_permission` FOREIGN KEY (`permission_id`) REFERENCES `tbl_pos_permissions` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_tbl_pos_role_permissions_role` FOREIGN KEY (`role_id`) REFERENCES `tbl_pos_roles` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
