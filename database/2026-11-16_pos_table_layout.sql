-- Existing pos_table_layout.php definition, matching tbl_pos_table_layout.csv.
-- Create only; an existing layout and its rows are never replaced.
CREATE TABLE IF NOT EXISTS `tbl_pos_table_layout` (
    `ID` INT NOT NULL AUTO_INCREMENT,
    `category_code` VARCHAR(100) NOT NULL,
    `unit_code` VARCHAR(100) NOT NULL,
    `layout_key` VARCHAR(100) NOT NULL DEFAULT 'ordering',
    `positions_json` LONGTEXT NULL,
    `groups_json` LONGTEXT NULL,
    `date_recorded` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `date_updated` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`ID`),
    UNIQUE KEY `uq_pos_table_layout_scope` (`category_code`, `unit_code`, `layout_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
